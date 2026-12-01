<?php
declare(strict_types=1);

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    return 'test-csrf-token';
}

require dirname(__DIR__) . '/app/domain.php';
require dirname(__DIR__) . '/app/views.php';

$tests = 0;
$failures = [];
$assert = static function (bool $condition, string $message) use (&$tests, &$failures): void {
    $tests++;
    if (!$condition) {
        $failures[] = $message;
    }
};

$recipes = [
    ['id' => 1, 'title' => 'Zucchini', 'preferences' => ['1' => 'like', '2' => 'like'], 'last_cooked' => '2025-01-01'],
    ['id' => 2, 'title' => 'Aubergine', 'preferences' => ['1' => 'like', '2' => 'neutral'], 'last_cooked' => null],
    ['id' => 3, 'title' => 'Paprika', 'preferences' => ['1' => 'neutral', '2' => 'dislike'], 'last_cooked' => null],
    ['id' => 4, 'title' => 'Tomate', 'preferences' => ['1' => 'neutral', '2' => 'neutral'], 'last_cooked' => '2026-03-01'],
];
$ranked = rank_recipes($recipes, ['1', '2']);
$assert(count($ranked) === 3, 'Ein einziges Dislike muss das Rezept ausschließen.');
$assert($ranked[0]['title'] === 'Zucchini', 'Mehr positive Bewertungen müssen zuerst sortiert werden.');
$assert($ranked[1]['title'] === 'Aubergine', 'Nie gekochte Rezepte müssen vor gekochten Rezepten stehen.');
$assert($ranked[1]['reason'] === '1 von 2 Anwesenden mögen es.', 'Vorschläge brauchen einen nachvollziehbaren Grund.');
$assert(rank_recipes($recipes, []) === [], 'Ohne anwesende Personen dürfen keine Vorschläge erscheinen.');

$neverCooked = rank_recipes([
    ['id' => 9, 'title' => 'B', 'preferences' => [], 'last_cooked' => null],
    ['id' => 8, 'title' => 'A', 'preferences' => [], 'last_cooked' => null],
], ['1']);
$assert($neverCooked[0]['title'] === 'A', 'Gleichstände müssen deterministisch nach Titel aufgelöst werden.');
$historyRanked = rank_recipes([
    ['id' => 10, 'title' => 'Neu', 'preferences' => ['1' => 'like'], 'last_cooked' => '2026-01-01'],
    ['id' => 11, 'title' => 'Alt', 'preferences' => ['1' => 'like'], 'last_cooked' => '2024-01-01'],
    ['id' => 12, 'title' => 'Ungekocht', 'preferences' => ['1' => 'like'], 'last_cooked' => null],
], ['1']);
$assert(
    array_column($historyRanked, 'title') === ['Ungekocht', 'Alt', 'Neu'],
    'Gleiche Vorlieben müssen noch nie gekochte und länger nicht gekochte Rezepte bevorzugen.'
);
$assert($historyRanked[0]['reason'] === 'Alle Anwesenden mögen es.', 'Alle positiven Bewertungen müssen sichtbar erklärt werden.');
$unanimousRanked = rank_unanimously_liked_recipes([
    ['id' => 20, 'title' => 'Neu', 'preferences' => ['1' => 'like', '2' => 'like'], 'last_cooked' => '2026-01-01'],
    ['id' => 21, 'title' => 'Nie gekocht', 'preferences' => ['1' => 'like', '2' => 'like'], 'last_cooked' => null],
    ['id' => 22, 'title' => 'Alt', 'preferences' => ['1' => 'like', '2' => 'like'], 'last_cooked' => '2024-01-01'],
    ['id' => 23, 'title' => 'Neutral', 'preferences' => ['1' => 'like', '2' => 'neutral'], 'last_cooked' => null],
    ['id' => 24, 'title' => 'Abgelehnt', 'preferences' => ['1' => 'like', '2' => 'dislike'], 'last_cooked' => null],
], ['1', '2']);
$assert(
    array_column($unanimousRanked, 'title') === ['Nie gekocht', 'Alt', 'Neu'],
    'Vorschläge müssen auf Rezepte mit ausschließlich positiven Bewertungen begrenzt sein und Historie priorisieren.'
);
$assert(
    $unanimousRanked[0]['reason'] === 'Alle Anwesenden mögen es; noch nie gekocht.',
    'Ungekochte einstimmig beliebte Vorschläge brauchen einen erklärenden Grund.'
);
$assert(
    rank_unanimously_liked_recipes($recipes, []) === [],
    'Ohne Anwesende dürfen keine einstimmigen Vorschläge erscheinen.'
);
$assert(
    resolve_attendance_status(null, 'present') === 'present'
        && resolve_attendance_status('absent', 'present') === 'absent'
        && resolve_attendance_status(null, null) === 'undecided',
    'Tagesbezogene Anwesenheit muss die wiederkehrende Vorgabe überschreiben.'
);
$assert(valid_iso_date('2026-11-29'), 'Gültiges ISO-Datum muss akzeptiert werden.');
$assert(!valid_iso_date('2026-02-30'), 'Ungültiges Kalenderdatum darf nicht akzeptiert werden.');
$assert(
    normalize_ingredient_quantity('1,5') === '1.500'
        && normalize_ingredient_quantity('1.5') === '1.500'
        && normalize_ingredient_quantity('') === null,
    'Zutatenmengen müssen Komma und Punkt als Dezimalzeichen akzeptieren und gespeichert normalisieren.'
);
$assert(
    format_ingredient_quantity('1.000') === '1'
        && format_ingredient_quantity('1.250') === '1,25'
        && format_ingredient_quantity('0.125') === '0,125',
    'Zutatenmengen müssen mit deutschem Komma und ohne unnötige Nachkommastellen angezeigt werden.'
);
$invalidQuantityRejected = false;
try {
    normalize_ingredient_quantity('1,2.3');
} catch (RuntimeException) {
    $invalidQuantityRejected = true;
}
$assert($invalidQuantityRejected, 'Ungültige Dezimaltrennzeichen müssen abgewiesen werden.');

$uiSuggestions = array_map(
    static fn(int $id): array => [
        'id' => $id,
        'title' => 'Gericht ' . $id,
        'reason' => 'Noch nie gekocht.',
    ],
    range(1, 25)
);
$suggestionDay = [
    'present_count' => 1,
    'liked_suggestions' => ['main' => $uiSuggestions],
];
$suggestionHtml = render_recipe_suggestions('2026-12-01', 'main', 'Hauptgericht', $suggestionDay);
$assert(
    substr_count($suggestionHtml, '<li') === 20
        && substr_count($suggestionHtml, ' hidden>') === 10,
    'Es dürfen höchstens 20 Vorschläge ausgegeben werden; zunächst bleiben die zweiten 10 verborgen.'
);
$assert(
    str_contains($suggestionHtml, 'Bis zu 10 weitere anzeigen')
        && str_contains($suggestionHtml, 'höchstens 20 Vorschläge'),
    'Bei mehr als 20 Vorschlägen müssen weitere Einträge begrenzt und angekündigt werden.'
);
$tenSuggestionHtml = render_recipe_suggestions('2026-12-01', 'main', 'Hauptgericht', [
    'present_count' => 1,
    'liked_suggestions' => ['main' => array_slice($uiSuggestions, 0, 10)],
]);
$assert(
    !str_contains($tenSuggestionHtml, 'data-show-more-suggestions'),
    'Der Button zum Nachladen darf bei höchstens 10 Vorschlägen nicht erscheinen.'
);
$manualPlanHtml = render_plan_course('2026-12-01', 'main', 'Hauptgericht', [
    'liked_suggestions' => ['main' => array_slice($uiSuggestions, 0, 2)],
    'plans' => [],
], [
    ['id' => 1, 'title' => 'Gericht 1', 'course' => 'main'],
    ['id' => 2, 'title' => 'Gericht 2', 'course' => 'main'],
]);
$assert(
    str_contains($manualPlanHtml, '<option value="1">Gericht 1</option>')
        && str_contains($manualPlanHtml, '<option value="2">Gericht 2</option>'),
    'Die manuelle Auswahl muss alle aktiven Rezepte einschließlich Vorschläge enthalten.'
);

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}
echo 'OK: ' . $tests . " Prüfungen\n";
