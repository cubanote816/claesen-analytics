<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * CLA-732 — the Vertex endpoint is read in exactly one runtime place
 * (VertexGeminiHttp), so no consumer can bypass the no-redirect helper, the
 * unsafe-host refusal (S6) or the residency warning (S2). The
 * opportunities:evaluate command keeps its own strict fail-closed guard (S5).
 *
 * CLA-773 (S5): the consumers no longer appear here because they all call
 * GeminiService, the single gate, which applies the helper. The gate is
 * allowlisted only for its CLA-702 timeout keys (services.gemini.timeout and
 * .connect_timeout); a dedicated test below pins that it never reads the URL.
 *
 * This is a static text scan: it catches the literal forms covered by
 * offendingForms() below (config keys, joined string literals, direct
 * env()/getenv() of GEMINI_API_URL outside config/services.php, hardcoded
 * hosts). Known limit: a key built at runtime from VARIABLES (for example
 * config($prefix.'.url'), or "services.$name.url") is out of scope, as is a
 * URL fetched from the database or any file outside the scanned
 * directories — it narrows the accidental bypass, it is not a proof.
 * The credential path is exempt only as exactly
 * config('services.gemini.service_account_path') inside
 * GoogleServiceAccountAuthService.
 *
 * CLA-773: main's two AI-observability files (AiUsageReportService and the
 * AiProvidersPage) read the config only to DISPLAY the model name and whether
 * credentials exist. They are NOT exempt as whole files: each is allowed
 * exactly the literal reads listed in EXACT_READS, with the expected number of
 * occurrences, evaluated on the original text like the credential reader. Any
 * other services.gemini.* key, a concatenated key, a different count of the
 * allowed reads, an env()/getenv() of GEMINI_API_URL or a hardcoded Vertex host
 * in those files is still flagged.
 *
 * CLA-773 (merge of main, user choice "Excepción documentada + ticket aparte"):
 * the guide-search embeddings (VertexEmbeddingClient, CLA-784/785/786) call
 * Vertex outside the gate until CLA-793. That file is allowed exactly its
 * literal config reads plus its one predict-URL template (EXACT_LITERALS); its
 * evaluation command only NAMES a key in its option help. CLA-780's
 * TranslateModelAttributesJob reads the gate timeout (with its literal default)
 * to size its time budget; it sends nothing.
 */
class VertexGeminiSourceGuardTest extends TestCase
{
    private const ALLOWED = [
        'config/services.php',
        'Modules/Intelligence/Services/VertexGeminiHttp.php',
        'Modules/Opportunities/Console/Commands/EvaluateOpportunitiesCommand.php',
    ];

    // The only file allowed to read the credential location, and only this key.
    private const CREDENTIAL_READER = 'Modules/Intelligence/Services/GoogleServiceAccountAuthService.php';

    private const AI_USAGE_REPORT = 'Modules/Intelligence/Services/AiUsageReportService.php';

    private const AI_PROVIDERS_PAGE = 'Modules/Intelligence/Filament/Pages/AiProvidersPage.php';

    private const GEMINI_SERVICE = 'Modules/Intelligence/Services/GeminiService.php';

    private const EMBEDDING_CLIENT = 'app/Support/Documentation/Rag/VertexEmbeddingClient.php';

    private const EMBEDDING_EVALUATION_COMMAND = 'app/Console/Commands/EvaluateDocumentationRetrievalCommand.php';

    private const TRANSLATION_JOB = 'Modules/Intelligence/Jobs/TranslateModelAttributesJob.php';

    // CLA-773: the exact literal reads each file may keep, as
    // [config key => [literal default argument or null for none, expected occurrences]].
    // The argument list is pinned exactly as it appears in the source: a read
    // with a changed or added default (or a missing one) is not the allowed read.
    // The observability files only DISPLAY the model name and whether
    // credentials exist (no default); they never send anything.
    private const EXACT_READS = [
        self::AI_USAGE_REPORT => ['services.gemini.url' => [null, 2], 'services.gemini.service_account_path' => [null, 1]],
        self::AI_PROVIDERS_PAGE => ['services.gemini.service_account_path' => [null, 1]],
        // The gate reads only its CLA-702 timeouts, with their literal defaults.
        self::GEMINI_SERVICE => ['services.gemini.timeout' => ['30', 1], 'services.gemini.connect_timeout' => ['10', 1]],
        // CLA-780: the job sizes its time budget from the gate timeout.
        self::TRANSLATION_JOB => ['services.gemini.timeout' => ['30', 1]],
        // Documented exception until CLA-793.
        self::EMBEDDING_CLIENT => [
            'services.gemini.embedding.enabled' => [null, 1],
            'services.gemini.embedding.model' => [null, 1],
            'services.gemini.embedding.dimensions' => [null, 1],
            'services.gemini.embedding.semantic_ratio' => [null, 1],
            'services.gemini.embedding.location' => [null, 1],
            'services.gemini.embedding.project' => [null, 1],
            'services.gemini.url' => [null, 1],
            'services.gemini.timeout' => ['30', 1],
            'services.gemini.connect_timeout' => ['10', 1],
        ],
    ];

    // Exact source literals a file may keep, with their expected count, removed
    // from the ORIGINAL text like EXACT_READS.
    private const EXACT_LITERALS = [
        self::EMBEDDING_CLIENT => ['"https://{$location}-aiplatform.googleapis.com/v1/projects/{$project}/locations/{$location}/publishers/google/models/{$model}:predict"' => 1],
        self::EMBEDDING_EVALUATION_COMMAND => ['(default: services.gemini.embedding.semantic_ratio)' => 1],
    ];

    private const SCANNED_DIRECTORIES = ['app', 'Modules', 'config', 'routes'];

    /**
     * The forms of reading the endpoint (or hardcoding it) found in $source.
     *
     * @return list<string>
     */
    private static function offendingForms(string $source, string $relativePath = ''): array
    {
        // The credential location is readable only by the auth service, and
        // only through exactly config('services.gemini.service_account_path').
        // CLA-737 S4: the exemption is applied to the ORIGINAL text, before
        // literals are joined, so a concatenated key is never exempted.
        if ($relativePath === self::CREDENTIAL_READER) {
            $source = preg_replace('/config\(\s*([\'"])services\.gemini\.service_account_path\1\s*\)/', '', $source) ?? $source;
        }

        $countMismatch = false;

        // CLA-773: the observability files keep only their exact literal reads,
        // with the expected count, also removed from the ORIGINAL text. A
        // different count leaves the reads in place, so they are flagged.
        foreach (self::EXACT_READS[$relativePath] ?? [] as $key => [$default, $expected]) {
            $pattern = '/config\(\s*([\'"])'.preg_quote($key, '/').'\1\s*'
                .($default === null ? '' : ',\s*'.preg_quote($default, '/').'\s*').'\)/';

            if (preg_match_all($pattern, $source) === $expected) {
                $source = preg_replace($pattern, '', $source) ?? $source;
            } else {
                $countMismatch = true;
            }
        }

        foreach (self::EXACT_LITERALS[$relativePath] ?? [] as $literal => $expected) {
            if (substr_count($source, $literal) === $expected) {
                $source = str_replace($literal, '', $source);
            } else {
                $countMismatch = true;
            }
        }

        // Join adjacent string literals ('services.' . 'gemini') before matching.
        $joined = preg_replace('/([\'"])\s*\.\s*([\'"])/', '', $source) ?? $source;

        $forms = [];

        // Strict: a missing allowed read or a different count is itself flagged.
        if ($countMismatch) {
            $forms[] = 'exact config reads missing or miscounted';
        }

        // Any `services.gemini` prefix in any quoting / accessor.
        if (preg_match('/services\.gemini/i', $joined) === 1) {
            $forms[] = 'services.gemini config key';
        }

        // The whole `services` array, then indexed: config('services')['gemini'].
        if (preg_match('/(?:config|get)\s*\(\s*[\'"]services[\'"]\s*[,)]/i', $joined) === 1) {
            $forms[] = 'whole services config array';
        }

        // Reading the endpoint env variable directly, bypassing config/services.php.
        if (preg_match('/\b(?:env|getenv)\s*\(\s*[\'"]GEMINI_API_URL[\'"]/i', $joined) === 1) {
            $forms[] = 'direct GEMINI_API_URL env read';
        }

        // Hardcoded Vertex host, with or without a scheme (http or https).
        if (preg_match('#https?://[^\s\'"]*aiplatform\.googleapis\.com|[a-z0-9]-aiplatform\.googleapis\.com#i', $joined) === 1) {
            $forms[] = 'hardcoded aiplatform.googleapis.com host';
        }

        return $forms;
    }

    /** The exact allowed reads of an observability file, each repeated its expected number of times. */
    private static function exactReads(string $relativePath): string
    {
        $source = '';

        foreach (self::EXACT_READS[$relativePath] as $key => [$default, $count]) {
            $source .= str_repeat("config('{$key}'".($default === null ? '' : ", {$default}").'); ', $count);
        }

        return $source;
    }

    /**
     * @return array<string, array{0: string, 1: bool, 2?: string}>
     */
    public static function bypassForms(): array
    {
        return [
            'config() single quotes' => ["config('services.gemini.url')", true],
            'config() double quotes' => ['config("services.gemini.url")', true],
            'config() prefix only' => ["config('services.gemini')", true],
            'config() nested array' => ["config('services.gemini')['url']", true],
            'config()->get' => ["config()->get('services.gemini.url')", true],
            'Config::get' => ["Config::get('services.gemini.url')", true],
            'Config facade FQN' => ['\\Illuminate\\Support\\Facades\\Config::get("services.gemini.url")', true],
            'concatenated key' => ["config('services.' . 'gemini.url')", true],
            'whole services array' => ["config('services')['gemini']['url']", true],
            'https hardcoded url' => ["\$u = 'https://europe-west1-aiplatform.googleapis.com/v1/x';", true],
            'http hardcoded url' => ["\$u = 'http://us-central1-aiplatform.googleapis.com/v1/x';", true],
            'concatenated hardcoded host' => ["\$u = 'https://' . 'us-central1-aiplatform.googleapis.com';", true],
            'service account path in the auth service is allowed' => ["config('services.gemini.service_account_path')", false, self::CREDENTIAL_READER],
            'service account path, double quotes, in the auth service' => ['config("services.gemini.service_account_path")', false, self::CREDENTIAL_READER],
            'concatenated service account path in the auth service is flagged' => ["config('services.gemini.' . 'service_account_path')", true, self::CREDENTIAL_READER],
            'concatenated service account path, double quotes, in the auth service is flagged' => ['config("services.gemini" . ".service_account_path")', true, self::CREDENTIAL_READER],
            'service account path in any other file is flagged' => ["config('services.gemini.service_account_path')", true, 'Modules/Intelligence/Services/AnotherService.php'],
            'service account path with no path context is flagged' => ["config('services.gemini.service_account_path')", true],
            'other subkey in the auth service is flagged' => ["config('services.gemini.project_id')", true, self::CREDENTIAL_READER],
            'endpoint url in the auth service is flagged' => ["config('services.gemini.url')", true, self::CREDENTIAL_READER],
            'longer subkey in the auth service is flagged' => ["config('services.gemini.service_account_path_x')", true, self::CREDENTIAL_READER],
            'auth service reading path AND url is flagged' => ["config('services.gemini.service_account_path'); config('services.gemini.url');", true, self::CREDENTIAL_READER],
            'usage report: exactly the allowed reads' => [self::exactReads(self::AI_USAGE_REPORT), false, self::AI_USAGE_REPORT],
            'usage report: an extra timeout key is flagged' => [self::exactReads(self::AI_USAGE_REPORT)."config('services.gemini.timeout');", true, self::AI_USAGE_REPORT],
            'usage report: a concatenated extra key is flagged' => [self::exactReads(self::AI_USAGE_REPORT)."config('services.gemini.' . 'timeout');", true, self::AI_USAGE_REPORT],
            'usage report: a concatenated url key is flagged' => [self::exactReads(self::AI_USAGE_REPORT)."config('services.' . 'gemini.url');", true, self::AI_USAGE_REPORT],
            'usage report: a third url read is flagged' => [self::exactReads(self::AI_USAGE_REPORT)."config('services.gemini.url');", true, self::AI_USAGE_REPORT],
            'usage report: fewer url reads than expected is flagged' => ["config('services.gemini.url'); config('services.gemini.service_account_path');", true, self::AI_USAGE_REPORT],
            'usage report: a hardcoded Vertex host is flagged' => [self::exactReads(self::AI_USAGE_REPORT)."\$u = 'https://us-central1-aiplatform.googleapis.com';", true, self::AI_USAGE_REPORT],
            'usage report: a direct GEMINI_API_URL env read is flagged' => [self::exactReads(self::AI_USAGE_REPORT)."env('GEMINI_API_URL');", true, self::AI_USAGE_REPORT],
            'usage report: the whole services array is flagged' => [self::exactReads(self::AI_USAGE_REPORT)."config('services')['gemini'];", true, self::AI_USAGE_REPORT],
            'providers page: exactly the allowed read' => [self::exactReads(self::AI_PROVIDERS_PAGE), false, self::AI_PROVIDERS_PAGE],
            'providers page: an extra timeout key is flagged' => [self::exactReads(self::AI_PROVIDERS_PAGE)."config('services.gemini.timeout');", true, self::AI_PROVIDERS_PAGE],
            'providers page: the endpoint url is flagged' => [self::exactReads(self::AI_PROVIDERS_PAGE)."config('services.gemini.url');", true, self::AI_PROVIDERS_PAGE],
            'providers page: a concatenated key is flagged' => [self::exactReads(self::AI_PROVIDERS_PAGE)."config('services.gemini.' . 'timeout');", true, self::AI_PROVIDERS_PAGE],
            'providers page: a second path read is flagged' => [self::exactReads(self::AI_PROVIDERS_PAGE)."config('services.gemini.service_account_path');", true, self::AI_PROVIDERS_PAGE],
            'providers page: a hardcoded Vertex host is flagged' => [self::exactReads(self::AI_PROVIDERS_PAGE)."\$u = 'https://us-central1-aiplatform.googleapis.com';", true, self::AI_PROVIDERS_PAGE],
            'providers page: missing credential read' => ['<?php', true, self::AI_PROVIDERS_PAGE],
            'usage report: missing credential read' => ["config('services.gemini.url'); config('services.gemini.url');", true, self::AI_USAGE_REPORT],
            'usage report: no reads at all' => ['<?php', true, self::AI_USAGE_REPORT],
            'gate: exactly the timeout reads' => [self::exactReads(self::GEMINI_SERVICE), false, self::GEMINI_SERVICE],
            'gate: a concatenated key is flagged' => [self::exactReads(self::GEMINI_SERVICE)."config('services.' . 'gemini.url');", true, self::GEMINI_SERVICE],
            'gate: a concatenated timeout key is flagged' => [self::exactReads(self::GEMINI_SERVICE)."config('services.gemini.' . 'timeout', 30);", true, self::GEMINI_SERVICE],
            'gate: a whole services read is flagged' => [self::exactReads(self::GEMINI_SERVICE)."config('services')['gemini']['url'];", true, self::GEMINI_SERVICE],
            'gate: the endpoint url is flagged' => [self::exactReads(self::GEMINI_SERVICE)."config('services.gemini.url');", true, self::GEMINI_SERVICE],
            'gate: a direct env read is flagged' => [self::exactReads(self::GEMINI_SERVICE)."env('GEMINI_API_URL');", true, self::GEMINI_SERVICE],
            'gate: a hardcoded host is flagged' => [self::exactReads(self::GEMINI_SERVICE)."\$u = 'https://us-central1-aiplatform.googleapis.com';", true, self::GEMINI_SERVICE],
            'gate: connect_timeout with a changed default is flagged' => ["config('services.gemini.timeout', 30); config('services.gemini.connect_timeout', 30);", true, self::GEMINI_SERVICE],
            'gate: timeout with a changed default is flagged' => ["config('services.gemini.timeout', 60); config('services.gemini.connect_timeout', 10);", true, self::GEMINI_SERVICE],
            'gate: timeout read with no default is flagged' => ["config('services.gemini.timeout'); config('services.gemini.connect_timeout', 10);", true, self::GEMINI_SERVICE],
            'gate: connect_timeout read with no default is flagged' => ["config('services.gemini.timeout', 30); config('services.gemini.connect_timeout');", true, self::GEMINI_SERVICE],
            'usage report: a display read with an added default is flagged' => ["config('services.gemini.url', 30); config('services.gemini.url'); config('services.gemini.service_account_path');", true, self::AI_USAGE_REPORT],
            'usage report: a path read with an added default is flagged' => ["config('services.gemini.url'); config('services.gemini.url'); config('services.gemini.service_account_path', '');", true, self::AI_USAGE_REPORT],
            'providers page: a display read with an added default is flagged' => ["config('services.gemini.service_account_path', 5);", true, self::AI_PROVIDERS_PAGE],
            'gate: a second timeout read is flagged' => [self::exactReads(self::GEMINI_SERVICE)."config('services.gemini.timeout', 30);", true, self::GEMINI_SERVICE],
            'env() single quotes' => ["env('GEMINI_API_URL')", true],
            'env() double quotes' => ['env("GEMINI_API_URL")', true],
            'env() with a default' => ["env('GEMINI_API_URL', 'x')", true],
            'getenv()' => ["getenv('GEMINI_API_URL')", true],
            'getenv() double quotes' => ['getenv("GEMINI_API_URL")', true],
            'env() of an unrelated variable' => ["env('GEMINI_MODEL')", false],
            'unrelated services key' => ["config('services.openai.key')", false],
            'doc mention without a host' => ['// the aiplatform.googleapis.com discovery document', false],
        ];
    }

    #[DataProvider('bypassForms')]
    public function test_the_matcher_detects_every_known_bypass_form(string $source, bool $shouldBeFlagged, string $relativePath = 'Modules/Example/Foo.php'): void
    {
        $this->assertSame($shouldBeFlagged, self::offendingForms($source, $relativePath) !== [], $source);
    }

    public function test_the_gate_reads_only_its_timeout_keys_never_the_endpoint(): void
    {
        $source = File::get(base_path('Modules/Intelligence/Services/GeminiService.php'));

        preg_match_all('/services\.gemini[\w.]*/i', $source, $matches);

        $keys = array_values(array_unique($matches[0]));
        sort($keys);

        $this->assertSame(['services.gemini.connect_timeout', 'services.gemini.timeout'], $keys);
        $this->assertSame(0, preg_match('/\b(?:env|getenv)\s*\(/i', $source), 'GeminiService must not read the environment');
        $this->assertSame(0, preg_match('#https?://|[a-z0-9]-aiplatform\.googleapis\.com#i', $source), 'GeminiService must not hardcode a URL or a Vertex host');
        $this->assertStringContainsString('$this->vertex->endpoint()', $source);
        $this->assertStringContainsString('$this->vertex->request(', $source);
        $this->assertSame(0, preg_match('/\bHttp::/', $source), 'GeminiService must send through VertexGeminiHttp, not the Http facade');
    }

    public function test_only_the_gate_the_helper_the_config_and_the_strict_command_reference_the_endpoint(): void
    {
        $offenders = [];

        foreach (self::SCANNED_DIRECTORIES as $directory) {
            foreach (File::allFiles(base_path($directory)) as $file) {
                if ($file->getExtension() !== 'php' || str_contains($file->getPathname(), DIRECTORY_SEPARATOR.'tests'.DIRECTORY_SEPARATOR)) {
                    continue;
                }

                $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen(base_path()) + 1));

                if (in_array($relative, self::ALLOWED, true)) {
                    continue;
                }

                if (self::offendingForms($file->getContents(), $relative) !== []) {
                    $offenders[] = $relative;
                }
            }
        }

        $this->assertSame([], $offenders, 'Read the Vertex endpoint through VertexGeminiHttp::endpoint(), not config() or a hardcoded URL, in: '.implode(', ', $offenders));
    }
}
