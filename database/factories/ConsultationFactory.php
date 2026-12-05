<?php

namespace Database\Factories;

use App\Models\Consultation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Consultation>
 */
class ConsultationFactory extends Factory
{
    protected $model = Consultation::class;

    public function definition(): array
    {
        // Realistic vital signs
        $weight = $this->faker->randomFloat(2, 50, 95);
        $height = $this->faker->randomFloat(2, 1.50, 1.85);
        $bmi = $weight / ($height * $height);

        // Realistic SOAP notes in Spanish
        $subjectiveOptions = [
            'Paciente refiere dolor abdominal de 3 días de evolución, tipo cólico, intensidad moderada.',
            'Paciente menciona cefalea frontal pulsátil desde hace 2 días, que aumenta con la luz.',
            'Refiere tos seca persistente desde hace una semana, sin fiebre.',
            'Paciente indica dolor en rodilla derecha al caminar, de inicio gradual.',
            'Menciona fatiga generalizada y dificultad para dormir en las últimas semanas.',
            'Refiere dolor de garganta y dificultad para deglutir desde ayer.',
            'Paciente indica mareos ocasionales y sensación de inestabilidad.',
        ];

        $objectiveOptions = [
            'Se observa paciente consciente, orientado, cooperador. Mucosas hidratadas. Abdomen blando, depresible, sin datos de irritación peritoneal.',
            'Paciente alerta, signos vitales estables. Faringe hiperémica, amígdalas aumentadas de tamaño sin exudado.',
            'Auscultación pulmonar con murmullo vesicular conservado, sin estertores. Campos pulmonares bien ventilados.',
            'Exploración de rodilla: leve edema, sin datos de derrame articular. Movilidad conservada con dolor a la flexión.',
            'Neurológico: pares craneales íntegros, fuerza muscular 5/5 en extremidades, reflejos osteotendinosos normales.',
            'Piel y mucosas bien hidratadas, llenado capilar inmediato. Corazón con ruidos rítmicos sin soplos.',
            'Abdomen: ruidos peristálticos presentes, no se palpan masas ni visceromegalias.',
        ];

        $assessmentOptions = [
            'Probable gastroenteritis aguda. Descartar patología quirúrgica.',
            'Cefalea tensional. Considerar migraña si persiste.',
            'Faringitis aguda, probable origen viral.',
            'Gonalgia derecha, probable tendinitis rotuliana.',
            'Síndrome de fatiga crónica. Descartar anemia y trastornos tiroideos.',
            'Infección de vías respiratorias superiores.',
            'Vértigo posicional paroxístico benigno a descartar.',
        ];

        $planOptions = [
            'Manejo sintomático con analgésicos. Dieta blanda. Hidratación oral abundante. Revalorar en 48 horas si no hay mejoría.',
            'Paracetamol 500mg cada 8 horas por 5 días. Evitar exposición a luz intensa. Cita de seguimiento en una semana.',
            'Reposo relativo. Abundantes líquidos. Antiinflamatorios si hay fiebre. Regresar si hay dificultad respiratoria.',
            'Aplicar hielo local 15 minutos 3 veces al día. Ibuprofeno 400mg cada 8 horas. Fisioterapia.',
            'Solicitar biometría hemática completa y perfil tiroideo. Mejorar higiene del sueño. Revalorar con resultados.',
            'Amoxicilina 500mg cada 8 horas por 7 días. Analgésicos según necesidad. Gárgaras con agua tibia y sal.',
            'Maniobras de Epley. Betahistina 16mg cada 8 horas. Evitar movimientos bruscos de cabeza.',
        ];

        return [
            'organization_id' => null,
            'patient_id' => null,
            'doctor_id' => null,
            'consulted_at' => $this->faker->dateTimeBetween('-30 days', 'now')->format('Y-m-d H:i:s'),
            'visit_kind' => $this->faker->randomElement(['PRIMERA_VEZ', 'SUBSECUENTE']),
            'clinic_or_hospital' => null,
            'consult_charge' => $this->faker->randomFloat(2, 400, 1200),
            'pulse' => $this->faker->numberBetween(60, 100),
            'bp_systolic' => $this->faker->numberBetween(110, 140),
            'bp_diastolic' => $this->faker->numberBetween(70, 90),
            'respiratory_rate' => $this->faker->numberBetween(14, 20),
            'temperature_c' => $this->faker->randomFloat(1, 36.0, 37.5),
            'oxygen_saturation' => $this->faker->numberBetween(95, 100),
            'glucose_mg_dl' => $this->faker->numberBetween(80, 120),
            'weight_kg' => round($weight, 2),
            'height_m' => round($height, 2),
            'bmi' => round($bmi, 1),
            'reason' => $this->faker->randomElement([
                'Dolor abdominal',
                'Cefalea',
                'Tos y malestar general',
                'Dolor articular',
                'Revisión general',
                'Control de enfermedad crónica',
                'Dolor de garganta',
            ]),
            'subjective' => $this->faker->randomElement($subjectiveOptions),
            'objective' => $this->faker->randomElement($objectiveOptions),
            'assessment' => $this->faker->randomElement($assessmentOptions),
            'plan' => $this->faker->randomElement($planOptions),
            'extra_notes' => null,
            'review_of_systems' => null,
            'physical_exam' => null,
            'created_by_user_id' => null,
        ];
    }
}
