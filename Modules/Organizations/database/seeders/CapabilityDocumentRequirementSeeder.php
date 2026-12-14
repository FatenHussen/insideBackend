<?php

namespace Modules\Organizations\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Organizations\Infrastructure\Persistence\Models\DocumentRequirement;

/**
 * FR-INV-01 AC-2 starting requirement list for the developer and
 * investment-company capabilities. Staff manage the list afterwards from the
 * dashboard; re-running the seeder never overwrites their edits.
 */
class CapabilityDocumentRequirementSeeder extends Seeder
{
    public function run(): void
    {
        foreach (self::requirements() as [$type, $code, $nameAr, $nameEn, $isRequired]) {
            DocumentRequirement::query()->firstOrCreate(
                ['organization_type' => $type, 'code' => $code],
                ['name_ar' => $nameAr, 'name_en' => $nameEn, 'is_required' => $isRequired, 'is_active' => true],
            );
        }
    }

    /** @return list<array{0: string, 1: string, 2: string, 3: string, 4: bool}> */
    public static function requirements(): array
    {
        return [
            ['property_developer', 'commercial_registration', 'السجل التجاري', 'Commercial registration', true],
            ['property_developer', 'developer_license', 'ترخيص مزاولة التطوير العقاري', 'Real estate development licence', true],
            ['property_developer', 'previous_projects', 'سابقة الأعمال', 'Portfolio of previous projects', false],
            ['investment_company', 'commercial_registration', 'السجل التجاري', 'Commercial registration', true],
            ['investment_company', 'investment_license', 'ترخيص مزاولة النشاط الاستثماري', 'Investment activity licence', true],
            ['investment_company', 'articles_of_association', 'عقد التأسيس', 'Articles of association', true],
        ];
    }
}
