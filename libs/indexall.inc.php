<?php
/**
 * Generate an index_all.html file inside $baseDir, built from the contents of
 * the index.html and index_??.html files located directly in $baseDir.
 *
 * The generated file starts with a doctype, a charset declaration and a small
 * inline script which holds every language version in a string dictionary,
 * then, depending on the value of the GET argument sLocale, writes out the
 * contents matching that language (only the primary language subtag is used,
 * so en-US or fr_FR match en/fr respectively; falling back to the default
 * language, "fr", which comes from index.html).
 *
 * Only files named exactly "index.html" or "index_xx.html" (two characters for
 * the language) directly inside $baseDir are considered.
 *
 * @param string $baseDir directory containing the index files
 * @return string|false path of the generated file, or false if fewer than two
 *                     languages are available
 */
function generateIndexAll($baseDir)
{
    $baseDir = rtrim($baseDir, '/\\');

    // Collect the contents of the index files, keyed by locale.
    $contents = array();
    $entries = @scandir($baseDir);
    if ($entries === false) {
        return false;
    }
    foreach ($entries as $entry) {
        $path = $baseDir . DIRECTORY_SEPARATOR . $entry;
        if (!is_file($path)) {
            continue;
        }
        if ($entry === 'index.html') {
            $locale = 'fr'; // default language
        } elseif (preg_match('/^index_([A-Za-z]{2})\.html$/', $entry, $matches)) {
            $locale = strtolower($matches[1]);
        } else {
            continue;
        }
        $contents[$locale] = file_get_contents($path);
    }
    // Only generate a multilingual index when several languages are available
    if (count($contents) < 2) {
        return false;
    }

    // Default language used when sLocale is missing or unknown, resolved now
    // so it can be baked directly into the generated script.
    if (isset($contents['fr'])) {
        $defaultLocale = 'fr';
    } else {
        $defaultLocale = key($contents);
    }

    // Inline the dictionary as JSON. JSON_HEX_TAG makes sure that sequences
    // like "</script>" inside the contents cannot terminate our script block.
    $json = json_encode($contents, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
    if ($json === false) {
        return false;
    }
    $defaultLocaleJson = json_encode($defaultLocale);

    // The doctype must come first, before the script, so that the document is
    // parsed in standards mode (a doctype written later by document.write would
    // be ignored). The charset meta guarantees UTF-8 decoding of the inlined
    // JSON before any sniffing. Both end up in an implicit <head>.
    $script = '<!DOCTYPE html>' . "\n"
        . '<meta charset="utf-8">' . "\n"
        . '<script type="text/javascript">' . "\n"
        . '(function () {' . "\n"
        . '    var indexAllContents = ' . $json . ';' . "\n"
        . '    var locale = null;' . "\n"
        . '    var match = /[?&]sLocale=([^&]*)/.exec(window.location.search);' . "\n"
        . '    if (match) {' . "\n"
        . '        try { locale = decodeURIComponent(match[1].replace(/\\+/g, " ")); } catch (e) { locale = null; }' . "\n"
        . '    }' . "\n"
        . '    if (locale) {' . "\n"
        . '        locale = locale.toLowerCase().split(/[-_]/)[0];' . "\n"
        . '    }' . "\n"
        . '    var content = (locale && indexAllContents.hasOwnProperty(locale))' . "\n"
        . '        ? indexAllContents[locale]' . "\n"
        . '        : indexAllContents[' . $defaultLocaleJson . '];' . "\n"
        . '    document.write(content);' . "\n"
        . '})();' . "\n"
        . '</script>';

    $target = $baseDir . DIRECTORY_SEPARATOR . 'index_all.html';
    if (file_put_contents($target, $script) === false) {
        return false;
    }
    return $target;
}