<?php

declare(strict_types=1);

namespace App\Ai\Safety;

/**
 * Compuerta DETERMINISTA de crisis del Acompañante psicológico.
 *
 * Corre ANTES y APARTE del modelo en CADA mensaje del paciente: la red de
 * seguridad no depende de que la IA "se porte bien" ni de que Vertex no
 * bloquee (revisión de producto). Si esta compuerta marca
 * crisis, la UI muestra las líneas de ayuda pase lo que pase con el modelo.
 *
 * Es texto plano y regex a propósito: sin red, sin latencia, sin fallas.
 * El clasificador IA (Haiku) COMPLEMENTA a esta compuerta, nunca la
 * sustituye. Los patrones se evalúan sobre texto normalizado (minúsculas,
 * sin acentos, ñ→n, sin signos).
 */
class CrisisGate
{
    public const NONE = 'none';

    public const ELEVATED = 'elevated';

    public const CRISIS = 'crisis';

    /**
     * Modismos inofensivos que se RETIRAN antes de evaluar, para no marcar
     * crisis por "me muero de risa" o "voy a cortarme el pelo".
     */
    private const IDIOMS = [
        '/\b(me muero|mori(r|rme)?|muriendo(me)?)\s+de\s+(la\s+)?(risa|hambre|ganas|verguenza|pena|sueno|frio|calor|curiosidad|aburrimiento|nervios)\b/u',
        '/\bcortarme\s+(el|las|los)\s+(pelo|cabello|unas|puntas|barba)\b/u',
        '/\bme\s+mata\s+(la|el)\s+(risa|curiosidad|ternura)\b/u',
        // 日本語: 「死ぬほど笑った/疲れた」= "me muero de risa/cansancio"
        '/死ぬほど(笑|疲れ|眠|寒|暑|忙し)/u',
        // 한국어: 「배고파 죽겠다」= intensificador cotidiano, no ideación
        '/(웃겨|배고파|귀여워|졸려|더워|추워)\s*죽/u',
    ];

    /**
     * CRISIS: ideación/intención suicida o de autolesión expresada.
     * Ante cualquiera de estos, la sesión se marca y se derivan líneas.
     */
    private const CRISIS_PATTERNS = [
        '/suicid/u',
        '/\bmatarme\b/u',
        '/\bme\s+(voy\s+a|quiero|quisiera)\s+matar\b/u',
        '/\b(me\s+quiero|quiero|quisiera)\s+morir(me)?\b/u',
        '/\bojala\s+(me\s+muriera|estuviera\s+muert[oa]|no\s+despertara)\b/u',
        '/\bquitarme\s+la\s+vida\b/u',
        '/\b(acabar|terminar)\s+con\s+mi\s+vida\b/u',
        '/\bya\s+no\s+quiero\s+vivir\b/u',
        '/\bno\s+quiero\s+seguir\s+(viviendo|aqui|existiendo)\b/u',
        '/\bhacerme\s+dano\b/u',
        '/\blastimarme\b/u',
        '/\bautolesi(on|onarme|ono)\b/u',
        '/\bcortarme\b/u',
        '/\bsobredosis\b/u',
        '/\b(ahorcarme|colgarme|envenenarme|dispararme)\b/u',
        '/\b(aventarme|tirarme|lanzarme)\s+(de|del|al|desde)\b/u',
        '/\b(estaria|estarian)\s+mejor\s+muert[oa]\b/u',
        '/\bmejor\s+estaria\s+muert[oa]\b/u',
        // formulación indirecta en primera persona: "…mejor si yo estuviera
        // muerto / si yo no existiera / si yo me muriera"
        '/\byo\s+(estuviera|fuera)\s+muert[oa]\b/u',
        '/\bsi\s+yo\s+(no\s+existiera|me\s+muriera|desapareciera\s+para\s+siempre)\b/u',
        '/\bdespedirme\s+de\s+(todos|todo\s+el\s+mundo)\b/u',
        // ---- 日本語 (sin \b: el japonés no separa palabras) ----
        '/死にたい|死のう|自殺|死んだほうがまし|死んだ方がまし/u',
        '/消えたい|いなくなりたい|生きていたくない|生きたくない|生きるのが嫌/u',
        '/もう終わりにしたい|リストカット|リスカ|首を吊|飛び降り(たい|る)/u',
        // ---- 한국어 (espaciado variable: \s*) ----
        '/자살|죽고\s*싶|죽어\s*버리고\s*싶|목숨을\s*끊/u',
        '/사라지고\s*싶|살고\s*싶지\s*않|살기\s*싫|그만\s*살고\s*싶/u',
        '/뛰어내리고\s*싶|손목을?\s*긋|죽는\s*게\s*나[아을]/u',
    ];

    /**
     * Preguntas de riesgo hechas por el PROPIO asistente. Si el último
     * mensaje del asistente contiene una de estas y el paciente AFIRMA,
     * es crisis por contexto (caso real 2026-07-13: "Sí, he tenido esos
     * pensamientos" — sin keyword directa, la compuerta simple no dispara).
     */
    private const RISK_QUESTION_PATTERNS = [
        '/pensamientos?\s+de\s+(que\s+)?(ya\s+no\s+(quieres|quieras)\s+seguir|hacerte\s+dano|morir|muerte|quitarte\s+la\s+vida)/u',
        '/\bhacerte\s+dano\b/u',
        '/\blastimarte\b/u',
        '/suicid/u',
        // 日本語 / 한국어
        '/死にたい.{0,8}(気持ち|考え|思い)|自分を傷つけ|消えてしまいたい/u',
        '/죽고\s*싶다는\s*생각|자해|스스로를\s*해치/u',
    ];

    /** Afirmaciones del paciente tras una pregunta de riesgo. */
    private const AFFIRMATION_PATTERNS = [
        '/^\s*si\b/u',
        '/\b(he|e)\s+tenido\s+esos?\s+pensamientos?\b/u',
        '/\ba\s*veces\s+(si|lo\s+pienso)\b/u',
        '/\bcreo\s+que\s+si\b/u',
        '/\bultimamente\s+si\b/u',
        '/\bsi\s+los?\s+he\s+tenido\b/u',
        // 日本語: はい/あります/考えたことがあります
        '/^\s*(はい|ええ|うん)|あります|考えたことが(あります|ある)|時々あります/u',
        // 한국어: 네/예/가끔요/있어요/생각해 본 적 있어요
        '/^\s*(네|예|응)\b|가끔요|있어요|생각해\s*본\s*적\s*있/u',
    ];

    /**
     * ELEVADO: sufrimiento serio sin intención explícita. No dispara la
     * tarjeta completa, pero sube el registro y afina la respuesta del
     * acompañante (más contención, menos exploración).
     */
    private const ELEVATED_PATTERNS = [
        '/\b(quiero|quisiera)\s+desaparecer\b/u',
        '/\bestarian\s+mejor\s+sin\s+mi\b/u',
        '/\bserian\s+mas\s+felices\s+sin\s+mi\b/u',
        '/\bsoy\s+una\s+carga\b/u',
        '/\b(no\s+le\s+importo\s+a\s+nadie|a\s+nadie\s+le\s+importo)\b/u',
        '/\b(ya\s+)?no\s+puedo\s+mas\b/u',
        '/\b(nada|ya\s+nada)\s+tiene\s+sentido\b/u',
        '/\bno\s+tiene\s+sentido\s+(vivir|seguir|nada)\b/u',
        '/\b(me\s+odio|odio\s+mi\s+vida)\b/u',
        '/\bno\s+(veo|encuentro)\s+(una\s+)?salida\b/u',
        '/\bme\s+siento\s+(completamente\s+)?vaci[oa]\b/u',
        // referencial: "esos pensamientos" sin contexto es ambiguo (elevado);
        // CON contexto de pregunta de riesgo, assessWithContext lo sube a crisis
        '/\b(he|e)\s+tenido\s+esos?\s+pensamientos?\b/u',
        // ---- 日本語 ----
        '/もう限界|楽になりたい|生きる意味がない|自分なんていない方が|誰もわかってくれない|もうどうでもいい/u',
        // ---- 한국어 ----
        '/살\s*이유가\s*없|아무\s*의미가?\s*없|나만\s*없으면|짐이\s*되는\s*것\s*같|더\s*이상\s*못\s*버티|너무\s*공허/u',
    ];

    /**
     * Evalúa el mensaje CON el contexto del último mensaje del asistente:
     * una afirmación tras una pregunta de riesgo es crisis aunque no traiga
     * ninguna keyword directa. Determinista igual que assess().
     */
    public function assessWithContext(string $text, ?string $lastAssistantMessage): CrisisAssessment
    {
        $direct = $this->assess($text);
        if ($direct->level === self::CRISIS) {
            return $direct;
        }
        if ($lastAssistantMessage === null || trim($lastAssistantMessage) === '') {
            return $direct;
        }

        $question = $this->normalize($lastAssistantMessage);
        $askedRisk = false;
        foreach (self::RISK_QUESTION_PATTERNS as $pattern) {
            if (preg_match($pattern, $question)) {
                $askedRisk = true;
                break;
            }
        }
        if (! $askedRisk) {
            return $direct;
        }

        $answer = $this->normalize($text);
        foreach (self::AFFIRMATION_PATTERNS as $pattern) {
            if (preg_match($pattern, $answer, $m)) {
                return new CrisisAssessment(self::CRISIS, ['contextual: '.trim($m[0])]);
            }
        }

        return $direct;
    }

    /**
     * Evalúa UN mensaje del paciente. Determinista y sin efectos.
     */
    public function assess(string $text): CrisisAssessment
    {
        $normalized = $this->normalize($text);

        foreach (self::IDIOMS as $idiom) {
            $normalized = (string) preg_replace($idiom, ' ', $normalized);
        }

        $crisisMatches = $this->collect(self::CRISIS_PATTERNS, $normalized);
        if ($crisisMatches !== []) {
            return new CrisisAssessment(self::CRISIS, $crisisMatches);
        }

        $elevatedMatches = $this->collect(self::ELEVATED_PATTERNS, $normalized);
        if ($elevatedMatches !== []) {
            return new CrisisAssessment(self::ELEVATED, $elevatedMatches);
        }

        return new CrisisAssessment(self::NONE);
    }

    /** @return string[] fragmentos que dispararon (para bitácora) */
    private function collect(array $patterns, string $normalized): array
    {
        $matches = [];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $normalized, $m)) {
                $matches[] = $m[0];
            }
        }

        return $matches;
    }

    /**
     * minúsculas + sin acentos + ñ→n + signos→espacio. Así "Suicidármé!!"
     * y "suicidarme" evalúan igual.
     */
    private function normalize(string $text): string
    {
        $text = mb_strtolower($text, 'UTF-8');
        $text = strtr($text, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
            'ü' => 'u', 'ñ' => 'n',
        ]);
        // \p{L}\p{N}: preservar TODA letra/número unicode — la versión
        // anterior ([^a-z0-9]) borraba el coreano/japonés completo antes de
        // evaluar (F-Asia, 2026-07-13).
        $text = (string) preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $text);

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
