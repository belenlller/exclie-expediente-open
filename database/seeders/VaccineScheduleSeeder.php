<?php

namespace Database\Seeders;

use App\Models\VaccineScheduleItem;
use Illuminate\Database\Seeder;

/**
 * Esquemas oficiales de vacunación por país (FASE 0 vacunas). Fuentes públicas
 * 2026: MX Cartilla Nacional/PRONAM, US CDC, Canadá (esquema federal), KR KDCA
 * 표준예방접종, JP MHLW 定期予防接種 + COVID transversal (INTL).
 * ja: 日本語はAI翻訳で、継続的に改善しています。 ko: PENDIENTE validación por hablante nativo antes de lanzar en Corea.
 * Idempotente por (country, code). Correr: php artisan db:seed --class=VaccineScheduleSeeder --force
 */
class VaccineScheduleSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->rows() as $i => $r) {
            VaccineScheduleItem::updateOrCreate(
                ['country' => $r['country'], 'code' => $r['code']],
                array_merge($r, ['sort_order' => $i])
            );
        }
        $this->command?->info('✓ Esquemas de vacunación: '.count($this->rows()).' ítems (MX/US/CA/KR/JP/INTL)');
    }

    private function rows(): array
    {
        $mx = [
            ['BCG', 'BCG', 'Tuberculosis', 'Al nacer', 1],
            ['HEPB', 'Hepatitis B', 'Hepatitis B', 'Al nacer', 1],
            ['HEXA', 'Hexavalente (DPaT+VPI+Hib+HepB)', 'Difteria, tosferina, tétanos, polio, Hib, Hep B', '2, 4, 6 y 18 meses', 4],
            ['ROTA', 'Rotavirus', 'Diarrea por rotavirus', '2 y 4 meses', 2],
            ['NEUMO', 'Neumocócica conjugada', 'Neumonía, meningitis', '2, 4 y 12 meses', 3],
            ['FLU', 'Influenza', 'Influenza estacional', '6 meses y anual', 2],
            ['SRP', 'SRP (Triple viral)', 'Sarampión, rubéola, parotiditis', '12 meses y 6 años', 2],
            ['DPT', 'DPT (refuerzo)', 'Difteria, tosferina, tétanos', '4 y 6 años', 2],
            ['VPH', 'VPH', 'Virus del papiloma humano', '5º de primaria / 11 años', 2],
            ['SR', 'SR (Doble viral)', 'Sarampión, rubéola', 'Adultos según campaña', 1],
            ['TD', 'Td (Tétanos-difteria)', 'Tétanos, difteria', 'Adultos, refuerzo c/10 años', 1],
        ];
        $us = [
            ['HEPB', 'Hepatitis B', 'Hepatitis B', 'Birth, 1-2 mo, 6-18 mo', 3],
            ['DTAP', 'DTaP', 'Diphtheria, tetanus, pertussis', '2, 4, 6, 15-18 mo, 4-6 y', 5],
            ['HIB', 'Hib', 'Haemophilus influenzae b', '2, 4, 6, 12-15 mo', 4],
            ['IPV', 'Polio (IPV)', 'Poliomyelitis', '2, 4, 6-18 mo, 4-6 y', 4],
            ['PCV', 'Pneumococcal (PCV)', 'Pneumococcal disease', '2, 4, 6, 12-15 mo', 4],
            ['ROTA', 'Rotavirus', 'Rotavirus', '2, 4 (6) mo', 3],
            ['MMR', 'MMR', 'Measles, mumps, rubella', '12-15 mo, 4-6 y', 2],
            ['VAR', 'Varicella', 'Chickenpox', '12-15 mo, 4-6 y', 2],
            ['HEPA', 'Hepatitis A', 'Hepatitis A', '12-23 mo (2 doses)', 2],
            ['FLU', 'Influenza', 'Seasonal flu', 'Annual from 6 mo', 1],
            ['HPV', 'HPV', 'Human papillomavirus', '11-12 y (2 doses)', 2],
            ['TDAP', 'Tdap', 'Tetanus, diphtheria, pertussis', '11-12 y', 1],
            ['MENACWY', 'Meningococcal ACWY', 'Meningococcal disease', '11-12 y, 16 y', 2],
        ];
        $ca = [
            ['DTAP', 'DTaP-IPV-Hib', 'Diphtheria, tetanus, pertussis, polio, Hib', '2, 4, 6, 18 mo', 4],
            ['PCV', 'Pneumococcal conjugate', 'Pneumococcal disease', '2, 4, 12 mo', 3],
            ['ROTA', 'Rotavirus', 'Rotavirus', '2, 4 mo', 2],
            ['MENC', 'Meningococcal C', 'Meningococcal C', '12 mo', 1],
            ['MMR', 'MMR', 'Measles, mumps, rubella', '12 mo, 18 mo', 2],
            ['VAR', 'Varicella', 'Chickenpox', '12-18 mo', 1],
            ['HEPB', 'Hepatitis B', 'Hepatitis B', 'Grade 6 / infancy (by province)', 3],
            ['HPV', 'HPV', 'Human papillomavirus', 'Grade 6-7', 2],
            ['TDAP', 'Tdap', 'Tetanus, diphtheria, pertussis', '14-16 y, adults', 1],
            ['FLU', 'Influenza', 'Seasonal flu', 'Annual from 6 mo', 1],
        ];
        $kr = [
            ['BCG', 'BCG (결핵)', '결핵', '생후 4주 이내', 1],
            ['HEPB', 'B형간염', 'B형간염', '0, 1, 6개월', 3],
            ['DTAP', 'DTaP (디프테리아·파상풍·백일해)', '디프테리아, 파상풍, 백일해', '2, 4, 6, 15-18개월, 만4-6세', 5],
            ['IPV', '폴리오 (IPV)', '소아마비', '2, 4, 6-18개월, 만4-6세', 4],
            ['HIB', 'Hib (b형헤모필루스)', 'b형 헤모필루스 인플루엔자', '2, 4, 6, 12-15개월', 4],
            ['PCV', '폐렴구균 (PCV)', '폐렴구균', '2, 4, 6, 12-15개월', 4],
            ['ROTA', '로타바이러스', '로타바이러스 위장관염', '2, 4 (6)개월', 3],
            ['MMR', 'MMR (홍역·유행성이하선염·풍진)', '홍역, 유행성이하선염, 풍진', '12-15개월, 만4-6세', 2],
            ['VAR', '수두', '수두', '12-15개월', 1],
            ['HEPA', 'A형간염', 'A형간염', '12-35개월 (2회)', 2],
            ['JE', '일본뇌염', '일본뇌염', '12개월부터', 5],
            ['FLU', '인플루엔자', '계절 인플루엔자', '생후 6개월부터 매년', 1],
            ['HPV', 'HPV (사람유두종바이러스)', '자궁경부암 등', '만 12세', 2],
        ];
        $jp = [
            ['HIB', 'ヒブ (Hib)', 'ヒブ感染症', '生後2・3・4か月, 12-17か月', 4],
            ['PCV', '小児用肺炎球菌', '肺炎球菌感染症', '生後2・3・4か月, 12-15か月', 4],
            ['HEPB', 'B型肝炎', 'B型肝炎', '生後2・3・7-8か月', 3],
            ['ROTA', 'ロタウイルス', 'ロタウイルス胃腸炎', '生後2・3(4)か月', 3],
            ['DTAP', '四種混合 (DPT-IPV)', 'ジフテリア・百日せき・破傷風・ポリオ', '生後3か月-, 追加', 4],
            ['BCG', 'BCG (結核)', '結核', '生後5-8か月', 1],
            ['MR', 'MR (麻しん風しん)', '麻しん, 風しん', '1歳, 小学校就学前', 2],
            ['VAR', '水痘', '水痘', '1-3歳 (2回)', 2],
            ['JE', '日本脳炎', '日本脳炎', '3歳-, 追加', 4],
            ['HPV', 'HPV (子宮頸がん)', 'ヒトパピローマウイルス', '小6-高1相当', 3],
            ['FLU', 'インフルエンザ', '季節性インフルエンザ', '生後6か月から毎年', 1],
        ];
        // COVID transversal (todos los países)
        $intl = [
            ['COVID19', 'COVID-19', 'COVID-19', 'Según campaña y refuerzos', 1, true],
        ];

        $out = [];
        foreach (['MX' => ['mx', $mx, 'es'], 'US' => ['us', $us, 'en'], 'CA' => ['ca', $ca, 'en'], 'KR' => ['kr', $kr, 'ko'], 'JP' => ['jp', $jp, 'ja']] as $cc => [$k, $list, $lang]) {
            foreach ($list as $r) {
                $out[] = ['country' => $cc, 'code' => $r[0], 'name' => $r[1], 'lang' => $lang,
                    'disease' => $r[2], 'recommended_age' => $r[3], 'doses' => $r[4], 'is_covid' => false];
            }
        }
        foreach ($intl as $r) {
            $out[] = ['country' => 'INTL', 'code' => $r[0], 'name' => $r[1], 'lang' => 'es',
                'disease' => $r[2], 'recommended_age' => $r[3], 'doses' => $r[4], 'is_covid' => true];
        }

        return $out;
    }
}
