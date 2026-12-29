<?php

namespace Modules\Content\Http\Controllers;

use App\Shared\Http\SupportContact;
use Illuminate\Contracts\View\View;
use Illuminate\Routing\Controller;
use Modules\Content\Infrastructure\Persistence\Models\AppScreen;

/**
 * The website's landing page. Its words are the app's welcome screen, which
 * the dashboard edits, so the site and the app say the same thing.
 */
final class WebsiteController extends Controller
{
    public function landing(): View
    {
        $welcome = AppScreen::findByKey(AppScreen::WELCOME);

        return view('content::landing', [
            'headline' => (string) ($welcome->headline_ar ?? 'INSIDE'),
            'body' => (string) ($welcome->body_ar ?? ''),
            'support' => SupportContact::toArray(),
        ]);
    }
}
