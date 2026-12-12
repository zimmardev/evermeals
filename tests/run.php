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

$allLikeRanked = rank_recipes_by_preferences([
    ['id' => 8, 'title' => 'B', 'preferences' => ['1' => 'like'], 'last_cooked' => null],
    ['id' => 9, 'title' => 'A', 'preferences' => ['1' => 'like'], 'last_cooked' => null],
], ['1']);
$assert(
    array_column($allLikeRanked, 'title') === ['A', 'B'],
    'Gleiche Vorlieben und Kochhistorie müssen deterministisch nach Titel und Rezept-ID aufgelöst werden.'
);
$preferenceRanked = rank_recipes_by_preferences([
    ['id' => 20, 'title' => 'Alle mögen', 'preferences' => ['1' => 'like', '2' => 'like', '3' => 'like'], 'last_cooked' => '2026-01-01'],
    ['id' => 21, 'title' => 'Zwei mögen', 'preferences' => ['1' => 'like', '2' => 'like', '3' => 'neutral'], 'last_cooked' => '2026-01-01'],
    ['id' => 22, 'title' => 'Eine mag', 'preferences' => ['1' => 'like', '2' => 'neutral', '3' => 'neutral'], 'last_cooked' => '2026-01-01'],
    ['id' => 23, 'title' => 'Alle neutral alt', 'preferences' => ['1' => 'neutral', '2' => 'neutral', '3' => 'neutral'], 'last_cooked' => '2024-01-01'],
    ['id' => 24, 'title' => 'Like und Dislike', 'preferences' => ['1' => 'like', '2' => 'dislike', '3' => 'neutral'], 'last_cooked' => '2023-01-01'],
    ['id' => 25, 'title' => 'Eine mag nicht', 'preferences' => ['1' => 'neutral', '2' => 'neutral', '3' => 'dislike'], 'last_cooked' => '2026-01-01'],
    ['id' => 26, 'title' => 'Alle mögen nicht', 'preferences' => ['1' => 'dislike', '2' => 'dislike', '3' => 'dislike'], 'last_cooked' => '2026-01-01'],
], ['1', '2', '3'], '2026-06-01');
$assert(
    array_column($preferenceRanked, 'title') === [
        'Alle mögen', 'Zwei mögen', 'Eine mag', 'Like und Dislike',
        'Alle neutral alt', 'Eine mag nicht', 'Alle mögen nicht',
    ],
    'Vorlieben müssen vor der Kochhistorie sortieren, und jedes Rezept muss unabhängig von Dislikes ein Kandidat bleiben.'
);
$assert(
    $preferenceRanked[3]['preference_score'] === $preferenceRanked[4]['preference_score']
        && $preferenceRanked[3]['last_cooked'] < $preferenceRanked[4]['last_cooked'],
    'Bei gleichem Vorliebenwert muss das länger zurückliegende Kochdatum zuerst kommen.'
);
$assert(
    rank_recipes_by_preferences($preferenceRanked, []) === [],
    'Ohne anwesende Personen dürfen keine Vorschläge erscheinen.'
);
$assert(
    $preferenceRanked[0]['reason'] === 'Alle mögen es. Zuletzt gekocht am 01.01.2026.'
        && format_display_date('2024-02-03') === '03.02.2024',
    'Begründungen müssen das letzte Kochdatum im deutschen Datumsformat anzeigen.'
);
$asOfRanked = rank_recipes_by_preferences([
    [
        'id' => 30,
        'title' => 'Zukunftshistorie',
        'preferences' => ['1' => 'like'],
        'cooked_dates' => ['2026-06-02', '2026-05-30'],
    ],
    ['id' => 31, 'title' => 'Vergangenheitshistorie', 'preferences' => ['1' => 'like'], 'last_cooked' => '2026-05-29'],
], ['1'], '2026-06-01');
$assert(
    $asOfRanked[0]['title'] === 'Vergangenheitshistorie'
        && $asOfRanked[1]['last_cooked'] === '2026-05-30',
    'Bei historischen Tagen muss die jüngste Kochhistorie vor diesem Tag für die Sortierung gelten.'
);
$manyCandidates = array_map(
    static fn(int $id): array => [
        'id' => $id,
        'title' => 'Rezept ' . $id,
        'preferences' => ['1' => ['like', 'neutral', 'dislike'][$id % 3]],
        'last_cooked' => null,
    ],
    range(1, 25)
);
$assert(
    count(rank_recipes_by_preferences($manyCandidates, ['1'])) === 25,
    'Die Vorschlagslogik muss alle aktiven Rezepte bewerten, auch wenn sie neutral oder abgelehnt wurden.'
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
$assert(
    str_contains($manualPlanHtml, 'type="search"')
        && str_contains($manualPlanHtml, 'data-run-recipe-search')
        && str_contains($manualPlanHtml, 'data-recipe-search'),
    'Die manuelle Rezeptauswahl muss eine clientseitige Suche ohne Reload enthalten.'
);
$plannedCourseHtml = render_plan_course('2026-12-01', 'main', 'Hauptgericht', [
    'liked_suggestions' => ['main' => []],
    'plans' => [
        'main' => [
            'recipe_id' => 1,
            'plan_id' => 7,
            'title' => 'Gericht 1',
            'status' => 'planned',
        ],
    ],
], [
    ['id' => 1, 'title' => 'Gericht 1', 'course' => 'main'],
]);
$assert(
    !str_contains($plannedCourseHtml, 'Als gekocht markieren')
        && str_contains($plannedCourseHtml, '?page=recipe&amp;id=1'),
    'Ein Planeintrag muss den Rezeptlink behalten, aber keinen Gekocht-Button mehr anzeigen.'
);
$recipeListHtml = render_recipes([
    'search' => '',
    'course' => 'all',
    'recipes' => [
        ['id' => 42, 'title' => 'Familiengericht', 'course' => 'main', 'active' => true, 'tags' => null],
    ],
]);
$assert(
    str_contains($recipeListHtml, 'aria-label="Vorlieben und Details: Familiengericht"')
        && str_contains($recipeListHtml, 'aria-label="Rezept bearbeiten: Familiengericht"')
        && str_contains($recipeListHtml, 'aria-label="Rezept löschen: Familiengericht"')
        && str_contains($recipeListHtml, 'class="action-icon"'),
    'Rezeptaktionen müssen als kompakte Symbole mit verständlichen zugänglichen Namen ausgegeben werden.'
);

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}
echo 'OK: ' . $tests . " Prüfungen\n";
