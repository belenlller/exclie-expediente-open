<?php

namespace App\Domain\Clinical\Services\Calculators;

class CardioCalculator
{
    /**
     * Calculate Mean Arterial Pressure (PAM).
     * PAM = (SBP + 2 * DBP) / 3
     */
    public function calculateMapPam(float $sbp, float $dbp): float
    {
        return round(($sbp + 2 * $dbp) / 3, 2);
    }

    /**
     * Estimate GFR using CKD-EPI 2021 creatinine equation.
     *
     * Simplified CKD-EPI (2021 race-free):
     *   Female: 142 × min(SCr/0.7, 1)^(-0.241) × max(SCr/0.7, 1)^(-1.200) × 0.9938^age × 1.012
     *   Male:   142 × min(SCr/0.9, 1)^(-0.302) × max(SCr/0.9, 1)^(-1.200) × 0.9938^age
     *
     * @param  float  $creatinine  Serum creatinine in mg/dL
     * @param  int  $age  Patient age in years
     * @param  string  $sex  'M' or 'F'
     * @return float eGFR in mL/min/1.73m²
     */
    public function calculateEgfrCkdEpi(float $creatinine, int $age, string $sex): float
    {
        $sex = strtoupper($sex);

        if ($sex === 'F') {
            $kappa = 0.7;
            $alpha = -0.241;
            $sexCoeff = 1.012;
        } else {
            $kappa = 0.9;
            $alpha = -0.302;
            $sexCoeff = 1.0;
        }

        $scrOverKappa = $creatinine / $kappa;
        $minTerm = pow(min($scrOverKappa, 1.0), $alpha);
        $maxTerm = pow(max($scrOverKappa, 1.0), -1.200);
        $ageTerm = pow(0.9938, $age);

        $egfr = 142 * $minTerm * $maxTerm * $ageTerm * $sexCoeff;

        return round($egfr, 2);
    }

    /**
     * Estimate 10-year cardiovascular risk using Framingham Risk Score.
     *
     * TODO: Implement full Framingham algorithm with validated coefficients.
     * Current implementation is a simplified placeholder that returns an approximate risk
     * based on key risk factors. Replace with validated coefficients for production.
     *
     * @param  array  $input  Keys: age, sex, chol_total, hdl, sbp, smoker (bool), diabetes (bool), bp_treated (bool)
     * @return float Estimated 10-year CV risk as percentage
     */
    public function calculateCvRiskFramingham(array $input): float
    {
        $age = $input['age'] ?? 50;
        $sex = strtoupper($input['sex'] ?? 'M');
        $cholTotal = $input['chol_total'] ?? 200;
        $hdl = $input['hdl'] ?? 50;
        $sbp = $input['sbp'] ?? 120;
        $smoker = $input['smoker'] ?? false;
        $diabetes = $input['diabetes'] ?? false;

        // Simplified risk estimation (placeholder — not clinically validated)
        $baseRisk = ($sex === 'M') ? 5.0 : 3.0;

        // Age contribution
        $baseRisk += max(0, ($age - 40) * 0.3);

        // Cholesterol ratio
        if ($hdl > 0) {
            $ratio = $cholTotal / $hdl;
            $baseRisk += max(0, ($ratio - 4) * 1.5);
        }

        // Blood pressure
        $baseRisk += max(0, ($sbp - 120) * 0.1);

        // Risk factors
        if ($smoker) {
            $baseRisk *= 1.5;
        }
        if ($diabetes) {
            $baseRisk *= 1.4;
        }

        return round(min($baseRisk, 80.0), 1);
    }

    /**
     * Classify cardiovascular risk level.
     */
    public function classifyRisk(float $riskPercent): string
    {
        if ($riskPercent < 10) {
            return 'bajo';
        }
        if ($riskPercent < 20) {
            return 'moderado';
        }

        return 'alto';
    }
}
