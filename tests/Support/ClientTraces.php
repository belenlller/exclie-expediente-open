<?php

namespace Tests\Support;

/**
 * Detector de rastros de clientes por HUELLAS (sin la lista en claro).
 *
 * La prueba de rastros necesita saber qué nombres buscar, pero escribirlos aquí revelaría justo lo
 * que se quiere ocultar. Por eso el repositorio solo guarda la huella SHA-256 de cada término ya
 * normalizado (minúsculas, sin acentos, sin espacios ni signos), con una sal fija. La lista en claro
 * vive fuera del repositorio, con quien mantiene el producto.
 *
 * Cómo busca:
 *  - Parte el texto en palabras (letras y dígitos), separando también camelCase y el paso de letra a
 *    dígito: «ClinicaNorte», «clínica-norte» y «Clínica Norte» dan la misma secuencia.
 *  - COMPLETOS: una o varias palabras seguidas cuya unión normalizada es exactamente el término.
 *  - PREFIJOS_FRASE: el inicio de una o varias palabras seguidas («Clínica del Nor…»).
 *  - PREFIJOS_PALABRA: el inicio de una sola palabra escrita sin separadores («Ejemplom…»).
 *
 * Límite conocido: una huella no resiste un ataque de diccionario. Quien pruebe candidatos puede
 * confirmar un término corto o adivinable. Sirve para no publicar la lista, no para hacerla secreta.
 *
 * Para agregar un término: `php tools/rastros/huella.php completo "Nombre"` imprime su huella y su
 * longitud; se pegan aquí sin el texto.
 */
final class ClientTraces
{
    /** Sal fija: cambia todas las huellas si se cambia (hay que regenerarlas con tools/rastros/huella.php). */
    public const SAL = 'exclie-expediente-rastros-v1|';

    /** Palabras seguidas que se unen como máximo para comparar. */
    private const MAX_PALABRAS = 8;

    /** @var array<string, true> huella => true */
    private const COMPLETOS = [
        '64a675d400ba8201ac25064b8c58d01cf75984645951c992b34bdb90bc41315a' => true,
        'e770cbafd743031f051218905931ee3f014bae9b9b76b2bf7c5d56a6c32d92f2' => true,
        'acfe118249d9c7f17c6dc2cf7e29a2e7f0deb3c4300c28d935351c016da056b9' => true,
        '1a771566705b4ab6da1098c5ffbf9fdc074b02db50f225783e803a49f9cfbcb5' => true,
        'cfa7a97cda1358e8cacb53433cb2b12da9e8a88bd3fbaa928ac08922eb36e34b' => true,
        '32b0b438d6bcff8f616c2d7fdb6a4d32ae7d0129bed50e3178d7fa65bae0c6d3' => true,
        '5acfc0b37d16d781df450a4883f5a0375f818a96f038e8f56786e4c90a354448' => true,
        'b2f49ebf93a4acdc255b33d807612cb8e73bec194c175953994128c237272b3c' => true,
        'e4d0f35ab10d322fe35550e0eea5231980ef1632faa3e3e6bb0192c75a3753e4' => true,
        'b1f0627f56b15ffadf5b50eb00afbcb2eb5deecc5aae02c9b843bd0c752d469f' => true,
        '1612d3510527f56ae8cce8ce9a58b1be467a95699ec1de9649e34b8bc381d9e8' => true,
        '5fe9737fa518cca5e4964d1b47d20ea2708953f06bcf83f3880cc485fa6f0269' => true,
        '719a0f9d0a4d2c57116f11df0d008c0e52153b742b8bbbfa940e2c992aa87359' => true,
        '75e85ee96a84b660ab9213db591bba16af5d70b5a0e01342dcf2dc35df415090' => true,
        '1372f001d5cc8486b548ca6d5b5545e192aac75198883198f6013412837a490f' => true,
        '3dba486f454ce1e2ba4351fc6eba64c7548129a915ec363efe8c413bda1d8df3' => true,
        '77a198e4df5450d66940a3ba9923aaf6561b9900e245121739c51d1074945301' => true,
        'ec88e88d59a04d586af22548cd72db150963542cf111047c0907141b1ef08b02' => true,
        '5f2368815446994104c1dd993df700495edac4ecfeb5fe4c3143801bb700f8a0' => true,
        'b0b0197a284031a9a3eb0463136ab6f6bb21ed6e0063989af7529dfee1c13a3e' => true,
        '2acb26b86fb1295327a19d832699eab4d6cd7d1763c4cb025a602440f03e58e7' => true,
        '2a732262e0206fbafe4d93eb01465a92c42463e511b8b20bfd01f3176ffc9a92' => true,
        'e54e13cd2ccec3bfb9372e671e9be4b9a083b4c145a03d0a57b9ce9784cdf15e' => true,
        '2d0449cb5b01975e24d0fba738c17ad6adb6244b325eda24fa14072aaa4dee14' => true,
        '9e66ea0d853195e2dd431f849920b8014ec34d6e62e897be97e32b32e315b6d0' => true,
        '3e039c6443890ddf1ed55bdf5190a082cb0bbe388a5aa830fec0a818c5f70aeb' => true,
        '76e6aee06996071d6edb587d34e51a98ec1997f1ca24accb6d470f7f036a036e' => true,
        'effc80c8bea83ae89996a9652def476cea53851846e1eb5032788cfe387c5501' => true,
        '7f6168122f9297246af904718a7188c6d6acdb229710077e4f8f30f3dc618a10' => true,
        '1b3b65e94d31703019de9363646732269d49c0d7ec8d9dd51e005a9c9a0a7edc' => true,
        '53a3d3c628b553e82908ffaa5ac37562fd15407774c52f19abb5878eb768e5bd' => true,
        '1ce19bc2201afc8c1972e43d727cee8017af2f5122ea0a58c32fdd015cf8264e' => true,
        'c724e680b41aad5c014af04311683fb79cab46d5419aa710f19f66bbfc093d34' => true,
        '23732302cd55166c9e654212b7f1f33f161db8aebca814fa54f9d5fec88032f5' => true,
        '9554c0d1fcdb39c0b9d1ba4460c8e0fff4545bcb2ab5fd65f46f1eea8abcaa7d' => true,
        'c49293a1442075cd022d4fd69e63faa12eed687e1e0034af434cb2386080f858' => true,
        '7f3da3a047aa8329a8d426b20d0c1680ece42a5cdbb316dfff88254e49836859' => true,
        'b7c61af94061daa5d883f9f01e00b6acf832f384f8130baf56d3f6f7ca2fc8c3' => true,
        'cc30b4dd6d901cafc042d31095547fd819d53427ed0073130bed655c10c7075d' => true,
        '9b9390afedad95c2464a62b59a99d18fa60c288e04afe702dab5457d8c476fc5' => true,
        '9161cac8e06fa86691ecc5121fa69d93ef7f58718b8824573000a807384b6948' => true,
        '9eff00d73d41bcbe0a58735f8343a3a43c59e9b69c91b4c00fac59a41c47aa4f' => true,
        'ee7682ab0ff969d4d5e1bb2b25b4261276434f4233ca44d1c13b2b84fa7d07b1' => true,
        'a3eaaa727deb3bae915830c2173f00f3f5f6ee03fe2020d3bdd81f25a552dfd9' => true,
        'ff42b522032466dda4d7d0f0c3d421d1c3dcbf131667a66b7f3ced3533bf086f' => true,
        '72678590c9a1a2aa5bcc65beab6e9c7165025805d70cdb23175199e6c6794687' => true,
        '007a1d67184e11f8f671fae01f42fe4a0ed278aad1c232b0ae48cea909e1ef07' => true,
        '0a506f73e9663a98308a4999a5bfac685858e7937139bcb0a03d317749877a07' => true,
        'ceabedbbf4a1d0289a114ec474d171842340da4e2b79bb2692196d7945f1286f' => true,
        'f4ae93d3a2d84a92db8b98d3f8e16c8101f533ab2969e042f7b9ae8b9856d11e' => true,
        '5a5c0b67663c5dc3c36ada8c32a64bd8154ae18488a9ffde57c20441c50cde74' => true,
        'a24424bfb1566a7bfcd7e228a53a962ccfd76d991b5503775bf78777685b02e6' => true,
        '1677fb456fd26bd6f42922bbae529eff919430f6ede9419abc331bab13813f82' => true,
        'afb63b331ed436679b08ad37861d98573fed4b63c9c8c47a25f459e8f9d9cfaa' => true,
        '0c12bdbd657466b1b69f0bb4b0aabbfcfe4c0bbaa81ce92de07550ade086658c' => true,
        'a3638a2ad05bc046ea497761f14dd513194c55c5be399b5761a00740a548ba1c' => true,
        'de9bbaa5db8cd16605b30bd30d4345e9a18a204cf3fedd14b2744ab68d51f705' => true,
        'e0410c494e7370824a43c2abe18a1d2047a56555b0663c9232ab2bf706a9d6ad' => true,
        '739b1024183fb793b213c351ffd5e7634d236ddfbd5dab4feea1302d8d3928e7' => true,
        '83cc92f9a494bd6e35ee5c60ddae77536f9d416753f6ce26be258e7414619b67' => true,
        '96e4c78a6aef1fadc7bd6e7a5591e6cddf9f8c687007839ce2411642ab61cdcc' => true,
        '87726ab69cfaf2582e897e8346a4dbf73fe194ed4115adf182ee0d2d8c9083d9' => true,
        'c8f3100b86ffdd9d9689438d236615c5da682320fb8e27e3cc635251c1cb2919' => true,
        'fb911ec06b58e1a74d83bf1988a6108099ce4b36cf12d80dbda9bb6c0c5c7cee' => true,
        '52269a7f7a6758409b0e33d2a25bc57c076efbf3402ec87401547c390cc0e443' => true,
        '3e73735f3c60b2dba526cddd25c70f390bc89eff4e85a7300556dd3a84cf79d4' => true,
        '554efb0d3b388ed1cacacd16e06d1684ccb28644d25684347180ac8ab8572d74' => true,
        'ffdbda0d3a5df70376ff11c3fcc27b655190ab1720b3b903ba747152b46dbd9f' => true,
        '971749878fa57d7c6718e1266189465ffe5db9781a86db2664f9c7b196fb7749' => true,
        '5c52bdd27e1a6e71d3b6bb92a6537dc2099834e812b42981649f3ff5a0f40a8d' => true,
        '22eff48509c6728e0695a3f354d4aa762692607ddee7cf0f5d057a9fd0e2d1b7' => true,
        'cf22cb3bafa4fdfb8050e02d74e2ad7656a09492fc4b3c2873a7ceda82025216' => true,
        'deceb45d1bbd3b12fea2d7c3381badc787d5fa66843cb83825bf175c0e1af5b3' => true,
        '7abcc6258c7778b0f43bc8c5ec04b70b1f7032c50593958aa4e1d57eba7fe477' => true,
        'eca00cc891a3437e279e6e2c21eb07ac934b8787249ee47bdef46eca9af99a8b' => true,
        'a8e69bd897a68776e146f8209dc893b654fb5780be1e285df261e7451a25c820' => true,
        '4e5294ec42b898ad5575bb4575d3e9c08d5efdab1a07eb0fd50a38bf8004f9ba' => true,
        '53c83398df70c559b46ee1240e9bf6ed0d052888f2f804f99eda68b4ef13c240' => true,
        '3eca9b47e8f4a196053cb3c66cbe0656aea7c8b4ed9974f0d1b161583a095624' => true,
        '1f320f4e6444f303c76f42609927d3efe126bd2861513def45272c26344099c2' => true,
        '1877e66e8bf0ab45dcba7438ff11c4195cc8cf7579b60c3e4dacc9ff77c4895b' => true,
        '90e065cdd990325b69d6adde1db27800988885143c11a59dc9e75db33eafded8' => true,
        '664de48b2cfb37571d944e953e13df62b79ee1be221fc08531e3749d73af8449' => true,
    ];

    /** @var array<int, array<string, true>> longitud del prefijo => [huella => true] */
    private const PREFIJOS_FRASE = [
        18 => ['93ddb36427f62710df08a826cb66239517090c2a3ec077db5a51fa8985d9160c' => true],
        26 => ['97f0f67bc860c5db2a36182e1dd8c8143ace54caf105f7d5ed95c6b737b34f92' => true],
    ];

    /** @var array<int, array<string, true>> longitud del prefijo => [huella => true] */
    private const PREFIJOS_PALABRA = [
        9 => ['384fdbb10f6136976c5d22a88804282bb981ea15e329dcdbc609e2221b2fd7c6' => true],
    ];

    /** @var array<int, true> longitudes (caracteres normalizados) de los términos completos; filtra antes de calcular huellas */
    private const LONGITUDES = [
        3 => true, 4 => true, 5 => true, 6 => true, 7 => true, 8 => true, 9 => true, 10 => true, 11 => true, 12 => true, 13 => true, 14 => true, 15 => true, 16 => true, 17 => true, 18 => true, 19 => true, 21 => true, 22 => true,
    ];

    /** Minúsculas y sin acentos (á → a, ñ → n, ü → u). */
    public static function fold(string $text): string
    {
        $text = mb_strtolower(mb_scrub($text, 'UTF-8'), 'UTF-8');
        if (class_exists(\Normalizer::class)) {
            $text = (string) \Normalizer::normalize($text, \Normalizer::FORM_D);

            return (string) preg_replace('/\p{Mn}+/u', '', $text);
        }

        return strtr($text, [
            'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
            'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i', 'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o', 'õ' => 'o',
            'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u', 'ñ' => 'n', 'ç' => 'c',
        ]);
    }

    /** Forma normalizada de un término: sin acentos, minúsculas y solo [a-z0-9]. */
    public static function normalize(string $term): string
    {
        return (string) preg_replace('/[^a-z0-9]+/', '', self::fold($term));
    }

    /** Huella de un término ya escrito como se escribe («Clínica Norte»). */
    public static function fingerprint(string $term): string
    {
        return self::hash(self::normalize($term));
    }

    private static function hash(string $normalized): string
    {
        return hash('sha256', self::SAL.$normalized);
    }

    /**
     * Rastros en un texto. Devuelve «línea N: «texto»» por cada coincidencia (el texto es la forma
     * normalizada de lo que se encontró, para poder corregirlo); lista vacía si no hay.
     *
     * @return list<string>
     */
    public static function find(string $text): array
    {
        $hallazgos = [];
        $palabras = [];   // palabras normalizadas, en orden
        $lineas = [];     // línea de cada palabra
        $prefijos = self::PREFIJOS_PALABRA !== [];

        // Línea por línea para no cargar en memoria un arreglo por palabra (los archivos de bloqueo pesan).
        foreach (preg_split('/\n/', mb_scrub($text, 'UTF-8')) ?: [] as $numero => $linea) {
            if ($linea === '' || ! preg_match('/[\p{L}\p{N}]/u', $linea)) {
                continue;
            }
            // Separa camelCase y letra/dígito antes de normalizar: «ClinicaNorte» y «Clínica Norte» quedan iguales.
            $partida = (string) preg_replace('/(?<=\p{Ll})(?=\p{Lu})|(?<=\p{L})(?=\p{N})|(?<=\p{N})(?=\p{L})/u', ' ', $linea);
            preg_match_all('/[a-z0-9]+/', self::fold($partida), $m);
            foreach ($m[0] as $palabra) {
                $palabras[] = $palabra;
                $lineas[] = $numero + 1;
            }

            // Prefijos dentro de una sola palabra escrita sin separadores (sin partir camelCase).
            if ($prefijos) {
                preg_match_all('/[a-z0-9]+/', self::fold($linea), $m2);
                foreach ($m2[0] as $palabra) {
                    foreach (self::PREFIJOS_PALABRA as $l => $huellas) {
                        if (strlen($palabra) >= $l && isset($huellas[self::hash(substr($palabra, 0, $l))])) {
                            $hallazgos[] = self::donde($numero + 1, substr($palabra, 0, $l).'…');
                        }
                    }
                }
            }
        }

        // Una o varias palabras seguidas (pueden cruzar el salto de línea, como un nombre partido).
        $maxLongitud = max(array_merge(array_keys(self::LONGITUDES), array_keys(self::PREFIJOS_FRASE), [0]));
        $n = count($palabras);
        for ($i = 0; $i < $n; $i++) {
            $union = '';
            for ($j = $i; $j < $n && $j < $i + self::MAX_PALABRAS; $j++) {
                $antes = strlen($union);
                $union .= $palabras[$j];
                $largo = strlen($union);

                if (isset(self::LONGITUDES[$largo]) && isset(self::COMPLETOS[self::hash($union)])) {
                    $hallazgos[] = self::donde($lineas[$i], $union);
                }
                foreach (self::PREFIJOS_FRASE as $l => $huellas) {
                    if ($antes < $l && $l <= $largo && isset($huellas[self::hash(substr($union, 0, $l))])) {
                        $hallazgos[] = self::donde($lineas[$i], substr($union, 0, $l).'…');
                    }
                }
                if ($largo >= $maxLongitud) {
                    break;
                }
            }
        }

        return $hallazgos;
    }

    private static function donde(int $linea, string $encontrado): string
    {
        return 'línea '.$linea.': «'.$encontrado.'»';
    }
}
