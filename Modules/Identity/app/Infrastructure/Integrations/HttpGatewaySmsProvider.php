<?php

namespace Modules\Identity\Infrastructure\Integrations;

use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Response;
use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;
use Modules\Identity\Domain\Contracts\SmsProviderInterface;
use RuntimeException;
use Throwable;

/**
 * Sends OTP codes through an operator HTTP gateway (Syriatel or MTN Syria
 * bulk SMS), configured entirely from `config('identity.sms.http')`.
 *
 * Nothing about the operator API is hard-coded: the URL, the method and
 * every parameter name come from the operator's signed API document via .env.
 * If a required value is missing, nothing is sent.
 *
 * Failures raise a RuntimeException whose message carries only the HTTP
 * status, never the URL, credentials, phone or code, because OtpAuthentication
 * turns any failure into a 503 and audits it.
 *
 * @phpstan-type GatewayConfig array{
 *     url: string|null, method: string, post_format: string,
 *     username_param: string|null, username: string|null,
 *     password_param: string|null, password: string|null,
 *     sender_param: string|null, sender: string|null,
 *     to_param: string|null, message_param: string|null,
 *     phone_format: string, extra_params: string|null,
 *     success_contains: string|null, timeout: int
 * }
 */
final class HttpGatewaySmsProvider implements SmsProviderInterface
{
    public function __construct(private HttpFactory $http) {}

    public function sendVerificationCode(string $phone, string $code): void
    {
        /** @var GatewayConfig $config */
        $config = config('identity.sms.http');
        $this->assertConfigured($config);

        $parameters = [];
        parse_str((string) ($config['extra_params'] ?? ''), $parameters);
        foreach (['username', 'password', 'sender'] as $field) {
            if (! empty($config[$field.'_param']) && ($config[$field] ?? '') !== '') {
                $parameters[$config[$field.'_param']] = $config[$field];
            }
        }
        $parameters[(string) $config['to_param']] = $this->formatPhone($phone, $config['phone_format']);
        $parameters[(string) $config['message_param']] = strtr((string) config('identity.sms.message'), [':code' => $code]);

        try {
            $request = $this->http->timeout(max(1, $config['timeout']))->acceptJson();
            $response = strtoupper($config['method']) === 'POST'
                ? ($config['post_format'] === 'json'
                    ? $request->asJson()->post((string) $config['url'], $parameters)
                    : $request->asForm()->post((string) $config['url'], $parameters))
                : $request->get((string) $config['url'], $parameters);
        } catch (Throwable) {
            throw new RuntimeException('SMS gateway unreachable.');
        }

        if (! $this->succeeded($response, $config['success_contains'] ?? null)) {
            throw new RuntimeException('SMS gateway rejected the message (HTTP '.$response->status().').');
        }
    }

    /** @param GatewayConfig $config */
    private function assertConfigured(array $config): void
    {
        $url = (string) ($config['url'] ?? '');
        if (! str_starts_with($url, 'https://') || empty($config['to_param']) || empty($config['message_param'])) {
            throw new RuntimeException('SMS gateway is not fully configured.');
        }
    }

    private function succeeded(Response $response, ?string $successContains): bool
    {
        if (! $response->successful()) {
            return false;
        }

        return $successContains === null || $successContains === ''
            || str_contains($response->body(), $successContains);
    }

    /** The gateway's expected number format, from the E.164 number OTP produces. */
    private function formatPhone(string $phone, string $format): string
    {
        if ($format === 'e164') {
            return $phone;
        }
        if ($format === 'international') {
            return ltrim($phone, '+');
        }

        try {
            $utility = PhoneNumberUtil::getInstance();
            $national = $utility->format($utility->parse($phone, 'SY'), PhoneNumberFormat::NATIONAL);
        } catch (NumberParseException) {
            throw new RuntimeException('SMS recipient could not be formatted.');
        }

        return (string) preg_replace('/\D+/', '', $national);
    }
}
