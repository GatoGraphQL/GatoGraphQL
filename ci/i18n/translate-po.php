<?php

declare(strict_types=1);

/**
 * Fill the empty msgstr entries of a PO file by calling Claude headlessly.
 *
 * Translation is "assisted via Claude Code": this only ever sends the strings
 * that are still UNTRANSLATED (DRY — already-translated strings, including ones
 * carried over from the translation memory / a previous run, are never re-sent).
 * Input/output is JSON, its shape fixed by a JSON Schema (`claude -p
 * --json-schema`), so quoting, placeholders and HTML survive intact.
 *
 * Usage:
 *   php translate-po.php <po-file> [--locale=xx_XX] [--batch=40] [--limit=N] [--model=sonnet]
 *
 * --limit is for smoke-testing (translate only the first N untranslated entries).
 */

require dirname(__DIR__, 2) . '/vendor/autoload.php';

use Gettext\Generators\Po;
use Gettext\Translations;

/**
 * The library's PO generator, writing an obsolete entry whose text runs over
 * several lines with `#~ ` on every one of them.
 *
 * The library prefixes only the first line of each value (`#~ msgid ""`) and
 * writes the lines that follow it bare, so every multi-line obsolete entry of
 * a catalog comes out malformed, and the next `msgmerge` refuses the file
 * with "inconsistent use of #~".
 */
final class ObsoleteEntriesPo extends Po
{
    protected static function addLines(array &$lines, $name, $value): void
    {
        if (!str_starts_with($name, '#~ ')) {
            parent::addLines($lines, $name, $value);
            return;
        }
        $valueLines = [];
        parent::addLines($valueLines, $name, $value);
        foreach ($valueLines as $index => $valueLine) {
            $lines[] = $index === 0 ? $valueLine : '#~ ' . $valueLine;
        }
    }
}

/** @return array<string,string> */
function parseArgs(array $argv): array
{
    $opts = ['batch' => '40', 'limit' => '0', 'model' => 'sonnet', 'locale' => ''];
    $opts['file'] = '';
    foreach (array_slice($argv, 1) as $arg) {
        if (str_starts_with($arg, '--')) {
            [$k, $v] = array_pad(explode('=', substr($arg, 2), 2), 2, '1');
            $opts[$k] = $v;
        } else {
            $opts['file'] = $arg;
        }
    }
    return $opts;
}

function localeToLanguageName(string $locale): string
{
    $map = [
        'es_ES' => 'Spanish (Spain)',
        'fr_FR' => 'French (France)',
        'pt_BR' => 'Portuguese (Brazil)',
        'pt_PT' => 'Portuguese (Portugal)',
        'de_DE' => 'German (Germany)',
        'nl_NL' => 'Dutch (Netherlands)',
        'it_IT' => 'Italian (Italy)',
        'ja'    => 'Japanese',
        'ja_JP' => 'Japanese',
        'zh_CN' => 'Chinese (Simplified)',
        'zh_TW' => 'Chinese (Traditional)',
        'ru_RU' => 'Russian',
        'pl_PL' => 'Polish (Poland)',
        'ko_KR' => 'Korean',
        'vi'    => 'Vietnamese',
        'th'    => 'Thai',
        'id_ID' => 'Indonesian',
        'tr_TR' => 'Turkish',
        'sv_SE' => 'Swedish (Sweden)',
        'el'    => 'Greek',
    ];
    return $map[$locale] ?? $locale;
}

/**
 * Call `claude -p` headlessly, piping the prompt via stdin, returning stdout.
 * The output is text, unless `$cliArgs` asks for another format.
 *
 * @param string[] $cliArgs
 */
function callClaude(string $prompt, string $model, array $cliArgs = ['--output-format', 'text'], int $maxAttempts = 4): string
{
    $lastError = 'unknown error';
    for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $cmd = sprintf(
            'claude -p --model %s %s',
            escapeshellarg($model),
            implode(' ', array_map('escapeshellarg', $cliArgs))
        );
        $process = proc_open($cmd, $descriptors, $pipes);
        if (!is_resource($process)) {
            $lastError = 'failed to start claude';
            sleep($attempt * 3);
            continue;
        }
        fwrite($pipes[0], $prompt);
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);
        if ($exit === 0 && trim((string) $stdout) !== '') {
            return (string) $stdout;
        }
        $lastError = "exit {$exit}: " . trim((string) $stderr);
        sleep($attempt * 5); // backoff before retrying a transient failure
    }
    throw new RuntimeException("claude failed after {$maxAttempts} attempts: {$lastError}");
}

/**
 * Call `claude -p` with a JSON Schema, so that its answer is valid JSON of
 * that shape (no escaping to get wrong, no prose or code fences around it),
 * and return it decoded, or null if it could not be obtained.
 *
 * @param array<string,mixed> $jsonSchema
 * @return array<string,mixed>|null
 */
function callClaudeForJson(string $prompt, string $model, array $jsonSchema): ?array
{
    $envelope = json_decode(
        callClaude($prompt, $model, [
            '--output-format', 'json',
            '--json-schema', json_encode($jsonSchema, JSON_UNESCAPED_SLASHES),
        ]),
        true
    );
    if (!is_array($envelope) || ($envelope['is_error'] ?? true) !== false) {
        return null;
    }
    $structuredOutput = $envelope['structured_output'] ?? null;
    return is_array($structuredOutput) ? $structuredOutput : null;
}

/**
 * The schema of the answer: an object with one property per key, each one a
 * translation, or (for plural entries) a list of exactly `$nplurals` of them.
 *
 * @param array<int|string> $keys
 * @return array<string,mixed>
 */
function buildTranslationsJsonSchema(array $keys, ?int $nplurals = null): array
{
    $valueSchema = $nplurals === null
        ? ['type' => 'string', 'minLength' => 1]
        : [
            'type' => 'array',
            'items' => ['type' => 'string', 'minLength' => 1],
            'minItems' => $nplurals,
            'maxItems' => $nplurals,
        ];
    /**
     * PHP turns the numeric keys into integers, which the schema can't take
     * as property names
     */
    $keys = array_map('strval', $keys);
    $properties = [];
    foreach ($keys as $key) {
        $properties[$key] = $valueSchema;
    }
    return [
        'type' => 'object',
        'properties' => (object) $properties,
        'required' => $keys,
        'additionalProperties' => false,
    ];
}

function buildPrompt(array $batch, string $language, string $locale): string
{
    $input = json_encode($batch, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    return <<<PROMPT
        You are localizing the "Gato GraphQL" WordPress plugin (a GraphQL server for WordPress) into {$language} (locale {$locale}).

        Translate the VALUES of the JSON object below from English to {$language}. The keys are numeric ids — keep them exactly as-is.

        Answer with a JSON object with the same keys and the translated values.

        Rules:
        - Preserve every placeholder verbatim: %s, %d, %1\$s, %2\$s, etc.
        - Preserve HTML tags and entities (<code>…</code>, <a href="…">, &amp;, etc.) and any Markdown.
        - Do NOT translate the contents of <code>…</code>, code identifiers, GraphQL keywords, field/type names, or URLs.
        - Preserve leading/trailing whitespace of each string.
        - Keep technical terms consistent and natural for a developer audience.

        {$input}
        PROMPT;
}

function buildPluralPrompt(array $batch, string $language, string $locale, int $nplurals): string
{
    $input = json_encode($batch, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    return <<<PROMPT
        You are localizing the "Gato GraphQL" WordPress plugin (a GraphQL server for WordPress) into {$language} (locale {$locale}).

        Each entry below has an English "singular" and "plural" form. Translate them into {$language}, producing exactly {$nplurals} plural form(s) per entry, in the order this locale's gettext Plural-Forms expects.

        Answer with a JSON object with the same numeric keys, each mapping to an array of {$nplurals} translated string(s).

        Rules: preserve every placeholder verbatim (%s, %d, %1\$s, ...), HTML tags/entities, the contents of <code>…</code>, and leading/trailing whitespace.

        {$input}
        PROMPT;
}

/**
 * Last-resort prompt for a single entry that keeps breaking JSON parsing
 * (typically because its translation contains double quotes the model fails to
 * escape). Asks for the raw translated text only — no JSON to mis-escape.
 */
function buildRawPrompt(string $original, string $language, string $locale): string
{
    return <<<PROMPT
        You are localizing the "Gato GraphQL" WordPress plugin (a GraphQL server for WordPress) into {$language} (locale {$locale}).

        Translate the text delimited by the markers below from English to {$language}.

        Output ONLY the translated text itself — no surrounding quotes, no JSON, no markdown, no code fences, no commentary.

        Rules:
        - Preserve every placeholder verbatim: %s, %d, %1\$s, %2\$s, etc.
        - Preserve HTML tags and entities and any Markdown, including any double quotes that appear in the text.
        - Do NOT translate the contents of <code>…</code>, code identifiers, GraphQL keywords, field/type names, or URLs.
        - Preserve leading/trailing whitespace.

        <text>{$original}</text>
        PROMPT;
}

/**
 * Translate one chunk of singular entries. A chunk whose model output won't
 * parse (or that comes back missing entries) is BISECTED to isolate the
 * offending entry, which is then retried on its own and finally via a raw
 * (non-JSON) prompt — so one poison entry can no longer silently sink a batch.
 * Returns the number of entries newly translated; entries that still fail are
 * left untranslated (and reported by the caller).
 *
 * @param \Gettext\Translation[] $chunk
 */
function translateChunk(array $chunk, string $language, string $locale, string $model, callable $persist): int
{
    if ($chunk === []) {
        return 0;
    }

    $batch = [];
    foreach (array_values($chunk) as $i => $translation) {
        $batch[(string) ($i + 1)] = $translation->getOriginal();
    }

    $result = null;
    try {
        $result = callClaudeForJson(
            buildPrompt($batch, $language, $locale),
            $model,
            buildTranslationsJsonSchema(array_keys($batch))
        );
    } catch (\RuntimeException $e) {
        fwrite(STDERR, "  ! claude error: {$e->getMessage()}\n");
    }

    $done = 0;
    /** @var \Gettext\Translation[] $failed */
    $failed = [];
    foreach (array_values($chunk) as $i => $translation) {
        $key = (string) ($i + 1);
        if (is_array($result) && isset($result[$key]) && is_string($result[$key]) && $result[$key] !== '') {
            $translation->setTranslation($result[$key]);
            $done++;
        } else {
            $failed[] = $translation;
        }
    }
    if ($done > 0) {
        $persist();
    }
    if ($failed === []) {
        return $done;
    }

    // More than one entry left: split to isolate the offender.
    if (count($failed) > 1) {
        $half = intdiv(count($failed), 2);
        $done += translateChunk(array_slice($failed, 0, $half), $language, $locale, $model, $persist);
        $done += translateChunk(array_slice($failed, $half), $language, $locale, $model, $persist);
        return $done;
    }

    // A single entry still failing through JSON: fall back to a raw-text prompt.
    $translation = $failed[0];
    $raw = translateSingleRaw($translation->getOriginal(), $language, $locale, $model);
    if ($raw !== null) {
        $translation->setTranslation($raw);
        $persist();
        return $done + 1;
    }
    fwrite(STDERR, "  ! left untranslated: \"" . shortenForLog($translation->getOriginal()) . "\"\n");
    return $done;
}

/**
 * Translate a single string via the raw (non-JSON) prompt, with retries.
 * Returns the translated text, or null if it could not be obtained.
 */
function translateSingleRaw(string $original, string $language, string $locale, string $model, int $maxAttempts = 2): ?string
{
    for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
        try {
            $response = callClaude(buildRawPrompt($original, $language, $locale), $model);
        } catch (\RuntimeException $e) {
            return null;
        }
        // strip accidental code fences, then surrounding whitespace
        $text = (string) preg_replace('/^```[a-z]*\s*|\s*```$/m', '', trim($response));
        $text = trim($text);
        if ($text !== '') {
            return $text;
        }
    }
    return null;
}

function shortenForLog(string $text): string
{
    $text = str_replace("\n", ' ', $text);
    return mb_strlen($text) > 60 ? mb_substr($text, 0, 57) . '...' : $text;
}

// --- main ---------------------------------------------------------------

$opts = parseArgs($argv);
$poFile = $opts['file'];
if ($poFile === '' || !is_file($poFile)) {
    fwrite(STDERR, "PO file not found: {$poFile}\n");
    exit(1);
}
$batchSize = max(1, (int) $opts['batch']);
$limit = (int) $opts['limit'];
$model = $opts['model'];

$locale = $opts['locale'];
if ($locale === '' && preg_match('/-([a-z]{2}(?:_[A-Z]{2})?)\.po$/', $poFile, $m)) {
    $locale = $m[1];
}
$language = localeToLanguageName($locale);

$translations = Translations::fromPoFile($poFile);

/** @var \Gettext\Translation[] $pending */
$pending = [];
/** @var \Gettext\Translation[] $pendingPlural */
$pendingPlural = [];
foreach ($translations as $translation) {
    if ($translation->getOriginal() === '') {
        continue; // header
    }
    if ($translation->getPlural() !== '') {
        if (!$translation->hasTranslation()) {
            $pendingPlural[] = $translation;
        }
        continue;
    }
    if ($translation->hasTranslation()) {
        continue; // already translated — never re-send (DRY)
    }
    $pending[] = $translation;
}

$totalUntranslated = count($pending);
if ($limit > 0) {
    $pending = array_slice($pending, 0, $limit);
}

// nplurals for this locale (from the PO's Plural-Forms header; default 2)
$pluralForms = $translations->getPluralForms();
$nplurals = is_array($pluralForms) && isset($pluralForms[0]) ? (int) $pluralForms[0] : 2;

if ($pending === [] && $pendingPlural === []) {
    echo "Nothing to translate in {$poFile} ({$locale}).\n";
    exit(0);
}

printf(
    "Translating %d of %d untranslated entries in %s -> %s (batch %d)\n",
    count($pending),
    $totalUntranslated,
    basename($poFile),
    $locale,
    $batchSize
);

// persist incrementally so a long run can be resumed
$persist = static function () use ($translations, $poFile): void {
    ObsoleteEntriesPo::toFile($translations, $poFile);
};

$done = 0;
foreach (array_chunk($pending, $batchSize) as $chunkIndex => $chunk) {
    $done += translateChunk($chunk, $language, $locale, $model, $persist);
    printf("  batch %d done (%d/%d translated so far)\n", $chunkIndex + 1, $done, count($pending));
}

// plural entries (skipped by --limit subsets, since they are few)
if ($limit === 0) {
    foreach (array_chunk($pendingPlural, $batchSize) as $chunkIndex => $chunk) {
        $batch = [];
        foreach ($chunk as $i => $translation) {
            $batch[(string) ($i + 1)] = [
                'singular' => $translation->getOriginal(),
                'plural' => $translation->getPlural(),
            ];
        }
        $result = null;
        for ($attempt = 1; $attempt <= 2 && $result === null; $attempt++) {
            try {
                $result = callClaudeForJson(
                    buildPluralPrompt($batch, $language, $locale, $nplurals),
                    $model,
                    buildTranslationsJsonSchema(array_keys($batch), $nplurals)
                );
            } catch (\RuntimeException $e) {
                fwrite(STDERR, "  ! plural batch {$chunkIndex}: {$e->getMessage()}\n");
                break;
            }
        }
        if ($result === null) {
            fwrite(STDERR, "  ! plural batch {$chunkIndex}: Claude gave no translations; left for next run\n");
            continue;
        }
        foreach ($chunk as $i => $translation) {
            $key = (string) ($i + 1);
            if (!isset($result[$key]) || !is_array($result[$key])) {
                continue;
            }
            $forms = array_slice(array_values($result[$key]), 0, $nplurals);
            if (count($forms) < $nplurals) {
                continue;
            }
            $allStrings = true;
            foreach ($forms as $form) {
                if (!is_string($form) || $form === '') {
                    $allStrings = false;
                    break;
                }
            }
            if (!$allStrings) {
                continue;
            }
            $translation->setTranslation($forms[0]);
            if ($nplurals > 1) {
                $translation->setPluralTranslations(array_slice($forms, 1, $nplurals - 1));
            }
            $done++;
        }
        ObsoleteEntriesPo::toFile($translations, $poFile);
        printf("  plural batch %d: %d entries (%d total)\n", $chunkIndex + 1, count($chunk), $done);
    }
}

printf("Done: %d entries translated in %s\n", $done, basename($poFile));

// Surface anything still untranslated so it can't slip through silently.
$remaining = 0;
foreach ($pending as $translation) {
    if (!$translation->hasTranslation()) {
        $remaining++;
    }
}
if ($limit === 0) {
    foreach ($pendingPlural as $translation) {
        if (!$translation->hasTranslation()) {
            $remaining++;
        }
    }
}
if ($remaining > 0) {
    fwrite(STDERR, sprintf(
        "WARNING: %d entr%s in %s still untranslated after all retries; re-run to retry.\n",
        $remaining,
        $remaining === 1 ? 'y' : 'ies',
        basename($poFile)
    ));
    exit(3);
}
