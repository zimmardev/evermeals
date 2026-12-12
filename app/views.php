<?php
declare(strict_types=1);

function h(mixed $value): string
{
    return e(is_scalar($value) ? (string) $value : '');
}

function post_form(string $action, array $hidden = [], ?string $confirm = null): string
{
    $html = '<form method="post"' . ($confirm === null ? '' : ' data-confirm="' . e($confirm) . '"') . '>';
    $html .= '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
    $html .= '<input type="hidden" name="action" value="' . e($action) . '">';
    foreach ($hidden as $name => $value) {
        $html .= '<input type="hidden" name="' . e($name) . '" value="' . e((string) $value) . '">';
    }
    return $html;
}

function recipe_action_icon(string $name): string
{
    $path = match ($name) {
        'heart' => '<path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8l1.1 1.1L12 21l7.8-7.5 1.1-1.1a5.5 5.5 0 0 0-.1-7.8Z"/>',
        'edit' => '<path d="m15 5 4 4M4 20l4.3-.9L19 8.4a2.1 2.1 0 0 0-3-3L5.3 16.1 4 20Z"/>',
        'delete' => '<path d="M3 6h18M8 6V4h8v2m3 0-1 14H6L5 6m5 4v7m4-7v7"/>',
        'pause' => '<path d="M8 5v14m8-14v14"/>',
        'play' => '<path d="m8 5 11 7-11 7V5Z"/>',
        default => throw new InvalidArgumentException('Unknown recipe action icon.'),
    };

    return '<svg class="action-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" '
        . 'stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
        . $path . '</svg>';
}

function render_layout(string $title, string $content, ?string $error = null): void
{
    $flash = take_flash();
    $appName = e((string) ($GLOBALS['config']['app']['name'] ?? 'Evermeals'));
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<meta name="theme-color" content="#194533">';
    echo '<meta name="apple-mobile-web-app-capable" content="yes">';
    echo '<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">';
    echo '<link rel="icon" type="image/svg+xml" href="assets/evermeals-mark.svg">';
    echo '<link rel="icon" href="favicon.ico" type="image/x-icon">';
    echo '<link rel="icon" type="image/png" sizes="192x192" href="assets/icons/evermeals-192.png">';
    echo '<link rel="apple-touch-icon" href="assets/icons/evermeals-192.png">';
    echo '<link rel="manifest" href="manifest.json" crossorigin="use-credentials">';
    echo '<title>' . e($title) . ' · ' . $appName . '</title>';
    echo '<link rel="stylesheet" href="assets/app.css"><script src="assets/app.js" defer></script></head><body>';
    echo '<header class="site-header"><a class="brand" href="?page=week">'
        . '<img class="brand-mark" src="assets/evermeals-mark.svg" width="42" height="42" alt="">'
        . '<span>' . $appName . '</span></a>';
    echo '<nav aria-label="Hauptnavigation"><a href="?page=week">Wochenplan</a>';
    echo '<a href="?page=recipes">Rezepte</a><a href="?page=people">Personen</a></nav></header>';
    echo '<main class="container"><h1>' . e($title) . '</h1>';
    if ($error !== null) {
        echo '<div class="notice error" role="alert">' . e($error) . '</div>';
    }
    if ($flash !== null) {
        echo '<div class="notice ' . e((string) $flash['type']) . '" role="status">' . e((string) $flash['message']) . '</div>';
    }
    echo '<div id="timer-status" class="notice warning" role="status" hidden></div>';
    echo '<div id="timer-dock" class="timer-dock" hidden></div>';
    echo $content . '</main><footer><p>Made with AI by '
        . '<a href="https://github.com/zimmardev" rel="noopener noreferrer">zimmardev</a>'
        . '</p></footer></body></html>';
}

function render_week(array $data): string
{
    $start = new DateTimeImmutable($data['week_start']);
    $previous = $start->modify('-7 days')->format('Y-m-d');
    $next = $start->modify('+7 days')->format('Y-m-d');
    $content = '<div class="week-nav"><a class="button secondary" href="?page=week&amp;week=' . e($previous) . '">← Vorherige Woche</a>';
    $content .= '<strong>' . e($start->format('d.m.Y')) . ' – ' . e($start->modify('+6 days')->format('d.m.Y')) . '</strong>';
    $content .= '<a class="button secondary" href="?page=week&amp;week=' . e($next) . '">Nächste Woche →</a></div>';

    $content .= render_weekly_attendance($data);

    if ($data['people'] === []) {
        $content .= '<div class="notice warning">Es gibt keine aktiven Personen. Füge zuerst Personen hinzu.</div>';
    }

    $today = date('Y-m-d');
    $initiallyOpenDate = isset($data['days'][$today]) ? $today : array_key_first($data['days']);
    foreach ($data['days'] as $date => $day) {
        $weekdayNames = [
            'Monday' => 'Montag', 'Tuesday' => 'Dienstag', 'Wednesday' => 'Mittwoch',
            'Thursday' => 'Donnerstag', 'Friday' => 'Freitag', 'Saturday' => 'Samstag',
            'Sunday' => 'Sonntag',
        ];
        $weekday = $weekdayNames[$day['date']->format('l')] ?? $day['date']->format('l');
        $open = $date === $initiallyOpenDate ? ' open' : '';
        $content .= '<details class="day-card"' . $open . '><summary class="day-summary"><strong>'
            . e($weekday . ', ' . $day['date']->format('d.m.Y')) . '</strong><span>'
            . (int) $day['present_count'] . ' anwesend</span>';
        if (isset($day['plans']['main'])) {
            $content .= '<span class="day-summary-plan">🍽 ' . e($day['plans']['main']['title']) . '</span>';
        }
        if (isset($day['plans']['dessert'])) {
            $content .= '<span class="day-summary-plan">🍰 ' . e($day['plans']['dessert']['title']) . '</span>';
        }
        $content .= '</summary><div class="day-content">';

        if ($day['has_undecided']) {
            $content .= '<div class="notice warning">Anwesenheit noch offen: Essensvorschläge können unvollständig sein.</div>';
        }

        $content .= post_form('attendance_save', ['date' => $date]);
        if ($data['people'] !== []) {
            $content .= '<div class="attendance-grid">';
            foreach ($data['people'] as $person) {
                $personId = (string) $person['id'];
                $selected = $day['attendance'][$personId] ?? 'undecided';
                $content .= '<label>' . e($person['name']) . '<select name="attendance[' . e($personId) . ']">';
                foreach (['present' => 'Anwesend', 'absent' => 'Abwesend', 'undecided' => 'Noch offen'] as $value => $label) {
                    $content .= '<option value="' . e($value) . '"' . ($selected === $value ? ' selected' : '') . '>'
                        . e($label) . '</option>';
                }
                $content .= '</select></label>';
            }
            $content .= '</div><div class="form-actions"><button type="submit">Anwesenheit speichern</button>';
            $content .= '<button class="secondary" type="submit" name="mark_all_present" value="1">'
                . 'Alle Personen anwesend</button></div>';
        }
        $content .= '</form>';
        $content .= render_dessert_day_toggle($date, $day['dessert_enabled']);

        $content .= render_plan_course($date, 'main', 'Hauptgericht', $day, $data['all_recipes']);
        if ($day['dessert_enabled']) {
            $content .= render_plan_course($date, 'dessert', 'Nachtisch', $day, $data['all_recipes']);
        }
        $content .= render_recipe_suggestions($date, 'main', 'Hauptgericht', $day);
        if ($day['dessert_enabled']) {
            $content .= render_recipe_suggestions($date, 'dessert', 'Nachtisch', $day);
        }
        $content .= '</div></details>';
    }
    return $content;
}

function render_dessert_day_toggle(string $date, bool $enabled): string
{
    $content = '<section class="dessert-day-control"><span class="muted">Nachtischplanung für diesen Tag: '
        . ($enabled ? 'aktiviert' : 'deaktiviert') . '</span>';
    $content .= post_form('dessert_day_toggle', ['meal_date' => $date]);
    $content .= '<input type="hidden" name="enabled" value="' . ($enabled ? '0' : '1') . '">';
    $content .= '<button class="secondary" type="submit">' . ($enabled ? 'Deaktivieren' : 'Aktivieren')
        . '</button></form></section>';
    return $content;
}

function render_plan_course(string $date, string $course, string $label, array $day, array $recipes): string
{
    $planned = $day['plans'][$course] ?? null;
    $content = '<section class="plan-course"><h3>' . e($label) . '</h3>';
    if ($planned !== null) {
        $content .= '<p class="planned">';
        $content .= '<a href="?page=recipe&amp;id=' . (int) $planned['recipe_id'] . '">' . e($planned['title']) . '</a>';
        $content .= $planned['status'] === 'cooked' ? ' · Gekocht' : ' · Geplant';
        $content .= ' · <a href="?page=cook&amp;id=' . (int) $planned['recipe_id'] . '">Kochen / Timer</a></p>';
        if ($planned['status'] !== 'cooked') {
            $content .= post_form('meal_plan_remove', [
                'plan_id' => (string) $planned['plan_id'],
                'week' => $date,
            ], 'Diesen ungekochten Planeintrag entfernen?');
            $content .= '<button class="danger-button" type="submit">'
                . 'Plan entfernen</button></form>';
        }
    } else {
        $content .= '<p class="muted">Noch nichts eingeplant.</p>';
    }

    $allowedRecipes = array_values(array_filter($recipes, static fn(array $recipe): bool => $recipe['course'] === $course));
    if ($allowedRecipes === []) {
        $content .= '<p class="empty-state">Noch keine aktiven Rezepte für diese Kategorie. '
            . '<a href="?page=recipe-form">Rezept anlegen</a></p></section>';
        return $content;
    }

    $searchId = 'recipe-search-' . $date . '-' . $course;
    $resultId = $searchId . '-results';
    $content .= '<details class="manual-choice"><summary>Anderes Rezept manuell auswählen</summary>';
    $content .= '<div class="recipe-search" data-recipe-search>';
    $content .= '<form method="post" class="recipe-search-form js-recipe-search" data-results="'
        . e($resultId) . '" hidden>';
    $content .= '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
    $content .= '<input type="hidden" name="action" value="plan_save">';
    $content .= '<input type="hidden" name="meal_date" value="' . e($date) . '">';
    $content .= '<input type="hidden" name="course" value="' . e($course) . '">';
    $content .= '<input type="hidden" name="recipe_id" value="">';
    $content .= '<label class="sr-only" for="' . e($searchId) . '">Rezeptnamen suchen</label>';
    $content .= '<div class="recipe-search-input"><input id="' . e($searchId) . '" type="search" maxlength="100" '
        . 'placeholder="Rezeptname eingeben"><button type="button" class="secondary" aria-label="Rezepte suchen" '
        . 'data-run-recipe-search><span class="search-icon" aria-hidden="true"></span></button></div>';
    $content .= '<p class="recipe-search-selected muted" aria-live="polite">Noch kein Rezept ausgewählt.</p>';
    $content .= '<button class="recipe-search-submit" type="submit" disabled>'
        . ($planned ? 'Manuelle Auswahl speichern' : 'Manuell einplanen') . '</button></form>';
    $content .= '<div id="' . e($resultId) . '" class="recipe-search-results" hidden aria-live="polite">';
    foreach ($allowedRecipes as $recipe) {
        $content .= '<button type="button" class="recipe-search-result" data-recipe-id="' . (int) $recipe['id']
            . '" data-recipe-title="' . e($recipe['title']) . '">' . e($recipe['title']) . '</button>';
    }
    $content .= '</div><div class="recipe-search-fallback">';
    $content .= post_form('plan_save', ['meal_date' => $date, 'course' => $course]);
    $content .= '<label for="recipe-fallback-' . e($date . '-' . $course) . '">Rezept auswählen</label>';
    $content .= '<select id="recipe-fallback-' . e($date . '-' . $course) . '" name="recipe_id" required>';
    $content .= '<option value="">Bitte auswählen</option>';
    foreach ($allowedRecipes as $recipe) {
        $selected = $planned !== null && (int) $planned['recipe_id'] === (int) $recipe['id'] ? ' selected' : '';
        $content .= '<option value="' . (int) $recipe['id'] . '"' . $selected . '>' . e($recipe['title']) . '</option>';
    }
    $content .= '</select><button class="secondary" type="submit">'
        . ($planned ? 'Manuelle Auswahl speichern' : 'Manuell einplanen') . '</button></form></div></div></details>';
    return $content . '</section>';
}

function render_weekly_attendance(array $data): string
{
    $weekdayNames = [
        1 => 'Montag', 2 => 'Dienstag', 3 => 'Mittwoch', 4 => 'Donnerstag',
        5 => 'Freitag', 6 => 'Samstag', 7 => 'Sonntag',
    ];
    $content = '<details class="panel recurring-attendance"><summary><strong>Wiederkehrende Anwesenheit einstellen</strong>'
        . '<span class="muted"> · gilt als Vorgabe, wenn für ein Datum noch nichts gespeichert ist</span></summary>';
    if ($data['people'] === []) {
        return $content . '<p class="empty-state">Lege zuerst aktive Personen an.</p></details>';
    }

    $content .= post_form('weekly_attendance_save');
    $content .= '<div class="recurring-grid">';
    foreach ($weekdayNames as $weekday => $label) {
        $content .= '<fieldset><legend>' . e($label) . '</legend>';
        foreach ($data['people'] as $person) {
            $personId = (string) $person['id'];
            $selected = $data['weekly_attendance'][$weekday][$personId] ?? 'undecided';
            $content .= '<label>' . e($person['name']) . '<select name="weekly_attendance[' . $weekday . ']['
                . e($personId) . ']">';
            foreach (['present' => 'Anwesend', 'absent' => 'Abwesend', 'undecided' => 'Noch offen'] as $value => $statusLabel) {
                $content .= '<option value="' . e($value) . '"' . ($selected === $value ? ' selected' : '') . '>'
                    . e($statusLabel) . '</option>';
            }
            $content .= '</select></label>';
        }
        $content .= '</fieldset>';
    }
    $content .= '</div><button type="submit">Wiederholung speichern</button></form></details>';
    return $content;
}

function render_recipe_suggestions(string $date, string $course, string $label, array $day): string
{
    $suggestions = $day['liked_suggestions'][$course] ?? [];
    $content = '<section class="recipe-suggestions"><h3>Vorschläge für ' . e($label) . '</h3>';
    if ($day['present_count'] === 0) {
        return $content . '<p class="muted">Markiere zuerst mindestens eine Person als anwesend.</p></section>';
    }
    if ($suggestions === []) {
        return $content . '<p class="muted">Für diese Kategorie gibt es keine aktiven Rezepte.</p></section>';
    }

    $content .= '<p class="muted">Nach den Vorlieben aller Anwesenden sortiert; bei gleichem Ergebnis stehen '
        . 'die am längsten nicht gekochten Gerichte zuerst. Maximal 20 Vorschläge.</p>';
    $listId = 'suggestions-' . $date . '-' . $course;
    $displayedSuggestions = array_slice($suggestions, 0, 20);
    $content .= '<ol id="' . e($listId) . '">';
    foreach ($displayedSuggestions as $index => $recipe) {
        $hidden = $index >= 10 ? ' hidden' : '';
        $content .= '<li' . $hidden . '><div><a href="?page=recipe&amp;id=' . (int) $recipe['id'] . '"><strong>'
            . e($recipe['title']) . '</strong></a><span class="muted">' . e($recipe['reason']) . '</span></div>';
        $content .= post_form('plan_save', [
            'meal_date' => $date,
            'course' => $course,
            'recipe_id' => (string) $recipe['id'],
        ]);
        $content .= '<button class="secondary" type="submit">Für diesen Tag einplanen</button></form></li>';
    }
    $content .= '</ol>';
    if (count($suggestions) > 10) {
        $content .= '<button class="secondary suggestion-more" type="button" data-show-more-suggestions="'
            . e($listId) . '" aria-controls="' . e($listId) . '">Bis zu 10 weitere anzeigen</button>';
    }
    if (count($suggestions) > 20) {
        $content .= '<p class="muted">Es werden höchstens 20 Vorschläge angezeigt.</p>';
    }
    return $content . '</section>';
}

function render_people(array $data): string
{
    $content = '<section class="panel"><h2>Person hinzufügen</h2>' . post_form('person_save');
    $content .= '<label>Name<input name="name" maxlength="100" required></label>';
    $content .= '<button type="submit">Hinzufügen</button></form></section>';
    $content .= '<section class="panel"><h2>Personen</h2>';
    if ($data['people'] === []) {
        return $content . '<p class="empty-state">Noch keine Personen vorhanden.</p></section>';
    }
    foreach ($data['people'] as $person) {
        $content .= '<div class="person-row">' . post_form('person_save', ['person_id' => (string) $person['id']]);
        $content .= '<label><span class="sr-only">Name</span><input name="name" maxlength="100" value="'
            . e($person['name']) . '" required></label><button type="submit">Umbenennen</button></form>';
        $content .= '<span class="status">' . ($person['active'] ? 'Aktiv' : 'Deaktiviert') . '</span>';
        $content .= post_form('person_toggle', ['person_id' => (string) $person['id']]);
        $content .= '<button class="secondary" type="submit">' . ($person['active'] ? 'Deaktivieren' : 'Aktivieren')
            . '</button></form></div>';
    }
    return $content . '</section>';
}

function render_recipes(array $data): string
{
    $content = '<div class="page-actions"><a class="button" href="?page=recipe-form">+ Rezept anlegen</a></div>';
    $content .= '<form method="get" class="search-form"><input type="hidden" name="page" value="recipes">';
    $content .= '<label for="q">Rezepte suchen</label><div class="search-row"><input id="q" name="q" value="'
        . e($data['search']) . '" maxlength="100" placeholder="Titel, Zutat oder Tag">';
    $content .= '<select name="course" aria-label="Rezeptkategorie">';
    foreach (['all' => 'Alle Rezepte', 'main' => 'Hauptgerichte', 'dessert' => 'Nachtische'] as $value => $label) {
        $content .= '<option value="' . e($value) . '"' . ($data['course'] === $value ? ' selected' : '') . '>'
            . e($label) . '</option>';
    }
    $content .= '</select><button type="submit">Anzeigen</button></div></form>';
    if ($data['recipes'] === []) {
        return $content . '<div class="empty-state">Keine passenden Rezepte. Lege ein Rezept an oder ändere die Suche.</div>';
    }
    $content .= '<div class="recipe-grid">';
    foreach ($data['recipes'] as $recipe) {
        $content .= '<article class="recipe-card"><div><span class="badge">'
            . ($recipe['course'] === 'dessert' ? 'Nachtisch' : 'Hauptgericht') . '</span>';
        if (!$recipe['active']) {
            $content .= ' <span class="badge inactive">Inaktiv</span>';
        }
        $content .= '<h2><a href="?page=recipe&amp;id=' . (int) $recipe['id'] . '">' . e($recipe['title']) . '</a></h2>';
        if ($recipe['tags'] !== null && $recipe['tags'] !== '') {
            $content .= '<p class="muted">' . e($recipe['tags']) . '</p>';
        }
        $content .= '</div><div class="card-actions"><a class="button secondary icon-button" href="?page=recipe&amp;id='
            . (int) $recipe['id'] . '" aria-label="Vorlieben und Details: ' . e($recipe['title'])
            . '" title="Vorlieben und Details">' . recipe_action_icon('heart') . '</a>';
        $content .= '<a class="button secondary icon-button" href="?page=recipe-form&amp;id=' . (int) $recipe['id']
            . '" aria-label="Rezept bearbeiten: ' . e($recipe['title']) . '" title="Bearbeiten">'
            . recipe_action_icon('edit') . '</a>' . post_form('recipe_toggle', ['recipe_id' => (string) $recipe['id']]);
        $toggleLabel = $recipe['active'] ? 'Rezept deaktivieren' : 'Rezept aktivieren';
        $content .= '<button class="secondary icon-button" type="submit" aria-label="' . $toggleLabel . ': '
            . e($recipe['title']) . '" title="' . ($recipe['active'] ? 'Deaktivieren' : 'Aktivieren') . '">'
            . recipe_action_icon($recipe['active'] ? 'pause' : 'play') . '</button></form>';
        $content .= post_form(
            'recipe_delete',
            ['recipe_id' => (string) $recipe['id']],
            'Dieses Rezept endgültig löschen? Rezepte mit Planeinträgen oder Kochhistorie können nicht gelöscht werden.'
        );
        $content .= '<button class="danger-button icon-button" type="submit" aria-label="Rezept löschen: '
            . e($recipe['title']) . '" title="Löschen">' . recipe_action_icon('delete') . '</button></form></div></article>';
    }
    return $content . '</div>';
}

function render_recipe_form(array $data): string
{
    $recipe = $data['recipe'];
    $isEdit = $recipe !== null;
    $content = '<p class="muted">Timer werden hier pro Schritt eingestellt. Portionen sind nur eine Rezeptangabe; '
        . 'Zutaten werden nicht automatisch skaliert.</p>';
    $content .= '<form method="post" enctype="multipart/form-data" class="form-stack">';
    $content .= '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
    $content .= '<input type="hidden" name="action" value="recipe_save">';
    if ($isEdit) {
        $content .= '<input type="hidden" name="recipe_id" value="' . (int) $recipe['id'] . '">';
    }
    $content .= '<label>Titel<input name="title" maxlength="180" required value="' . e($recipe['title'] ?? '') . '"></label>';
    $content .= '<label>Beschreibung<textarea name="description" rows="3" maxlength="10000">'
        . e($recipe['description'] ?? '') . '</textarea></label>';
    $content .= '<div class="form-grid"><label>Art<select name="course">';
    foreach (['main' => 'Hauptgericht', 'dessert' => 'Nachtisch'] as $value => $label) {
        $selected = ($recipe['course'] ?? 'main') === $value ? ' selected' : '';
        $content .= '<option value="' . e($value) . '"' . $selected . '>' . e($label) . '</option>';
    }
    $content .= '</select></label><label>Portionen (optional, nur Information)<input name="servings" type="number" min="1" max="1000" value="'
        . e(isset($recipe['servings']) ? (string) $recipe['servings'] : '') . '"></label></div>';
    $content .= '<section class="repeat-section"><div class="section-heading"><h2>Zutaten</h2><button type="button" class="secondary" data-add-row="ingredients">+ Zutat</button></div>';
    $content .= '<div id="ingredients" class="repeat-list">';
    $ingredients = $recipe['ingredients'] ?? [[]];
    foreach ($ingredients as $ingredient) {
        $content .= '<div class="repeat-row ingredient-row"><label>Zutat<input name="ingredient_name[]" maxlength="180" value="'
            . e($ingredient['name'] ?? '') . '"></label><label>Menge<input name="ingredient_quantity[]" type="text" inputmode="decimal" maxlength="14" placeholder="z. B. 1,5" value="'
            . e(format_ingredient_quantity($ingredient['quantity'] ?? null)) . '"></label>';
        $content .= '<label>Einheit<input name="ingredient_unit[]" maxlength="60" value="' . e($ingredient['unit'] ?? '') . '"></label>';
        $content .= '<button type="button" class="remove-row secondary" aria-label="Zutat entfernen">Entfernen</button></div>';
    }
    $content .= '</div><div class="repeat-footer"><button type="button" class="secondary" data-add-row="ingredients">+ Zutat</button></div></section>';
    $content .= '<section class="repeat-section"><div class="section-heading"><h2>Zubereitungsschritte</h2><button type="button" class="secondary" data-add-row="steps">+ Schritt</button></div>';
    $content .= '<div id="steps" class="repeat-list">';
    $steps = $recipe['steps'] ?? [[]];
    foreach ($steps as $index => $step) {
        $minutes = isset($step['timer_seconds']) && $step['timer_seconds'] !== null
            ? (string) round((int) $step['timer_seconds'] / 60, 2) : '';
        $content .= '<div class="repeat-row step-row"><label>Schritt ' . ($index + 1)
            . '<textarea name="step_instruction[]" rows="3" maxlength="4000">'
            . e($step['instruction'] ?? '') . '</textarea></label>';
        $content .= '<label>Timer (Minuten, optional)<input name="step_timer_minutes[]" type="number" min="0.1" max="1440" step="0.1" value="'
            . e($minutes) . '"></label><button type="button" class="remove-row secondary" aria-label="Schritt entfernen">Entfernen</button></div>';
    }
    $content .= '</div><div class="repeat-footer"><button type="button" class="secondary" data-add-row="steps">+ Schritt</button></div></section>';
    $content .= '<label>Tags, durch Kommas getrennt<input name="tags" maxlength="1000" value="'
        . e(implode(', ', $recipe['tags'] ?? [])) . '"></label>';
    $content .= '<div class="form-grid"><label>Quellenname (optional)<input name="source_name" maxlength="180" value="'
        . e($recipe['source_name'] ?? '') . '"></label><label>Quellenlink (optional)<input name="source_url" type="url" maxlength="2048" value="'
        . e($recipe['source_url'] ?? '') . '"></label></div>';
    $content .= '<label>Rezeptbild (JPEG, PNG oder WebP; maximal 5 MB)<input name="recipe_image" type="file" accept="image/jpeg,image/png,image/webp"></label>';
    if (!empty($recipe['image_id'])) {
        $content .= '<p><img class="recipe-image-preview" src="?page=image&amp;id=' . (int) $recipe['id'] . '" alt="Aktuelles Rezeptbild"></p>';
        $content .= '<label class="inline"><input type="checkbox" name="remove_image" value="1"> Aktuelles Bild beim Speichern entfernen</label>';
    }
    $content .= '<div class="form-actions"><button type="submit">' . ($isEdit ? 'Änderungen speichern' : 'Rezept erstellen') . '</button>';
    $content .= '<a class="button secondary" href="' . ($isEdit ? '?page=recipe&amp;id=' . (int) $recipe['id'] : '?page=recipes') . '">Abbrechen</a></div></form>';
    return $content;
}

function render_recipe(array $data): string
{
    $recipe = $data['recipe'];
    $content = '<div class="page-actions"><a class="button" href="?page=cook&amp;id=' . (int) $recipe['id'] . '">Kochen / Timer starten</a>';
    $content .= '<a class="button secondary icon-button" href="?page=recipe-form&amp;id=' . (int) $recipe['id']
        . '" aria-label="Rezept bearbeiten: ' . e($recipe['title']) . '" title="Bearbeiten">'
        . recipe_action_icon('edit') . '</a>';
    $content .= post_form(
        'recipe_delete',
        ['recipe_id' => (string) $recipe['id']],
        'Dieses Rezept endgültig löschen? Rezepte mit Planeinträgen oder Kochhistorie können nicht gelöscht werden.'
    );
    $content .= '<button class="danger-button icon-button" type="submit" aria-label="Rezept löschen: '
        . e($recipe['title']) . '" title="Löschen">' . recipe_action_icon('delete') . '</button></form></div>';
    if (!$recipe['active']) {
        $content .= '<div class="notice warning">Dieses Rezept ist deaktiviert und wird nicht vorgeschlagen.</div>';
    }
    $content .= '<div class="recipe-detail">';
    if ($recipe['image_id']) {
        $content .= '<img class="recipe-image" src="?page=image&amp;id=' . (int) $recipe['id'] . '" alt="Rezeptbild für ' . e($recipe['title']) . '">';
    }
    $content .= '<p class="badge">' . ($recipe['course'] === 'dessert' ? 'Nachtisch' : 'Hauptgericht') . '</p>';
    if ($recipe['servings']) {
        $content .= '<p class="muted">Angabe: ' . (int) $recipe['servings'] . ' Portionen · keine automatische Skalierung</p>';
    }
    if ($recipe['description'] !== '') {
        $content .= '<p class="description">' . nl2br(e($recipe['description'])) . '</p>';
    }
    if ($recipe['tags'] !== []) {
        $content .= '<p class="tag-list">' . e(implode(' · ', $recipe['tags'])) . '</p>';
    }
    if ($recipe['ingredients'] !== []) {
        $content .= '<section><h2>Zutaten</h2><ul class="ingredient-list">';
        foreach ($recipe['ingredients'] as $ingredient) {
            $parts = [];
            $quantity = format_ingredient_quantity($ingredient['quantity']);
            if ($quantity !== '') {
                $parts[] = $quantity;
            }
            if ($ingredient['unit'] !== null && $ingredient['unit'] !== '') {
                $parts[] = $ingredient['unit'];
            }
            $content .= '<li><strong>' . e(implode(' ', $parts)) . '</strong> '
                . e($ingredient['name']) . '</li>';
        }
        $content .= '</ul></section>';
    }
    if ($recipe['steps'] !== []) {
        $content .= '<section><h2>Zubereitung</h2><ol class="steps">';
        foreach ($recipe['steps'] as $step) {
            $content .= '<li>' . nl2br(e($step['instruction']));
            if ($step['timer_seconds'] !== null) {
                $content .= '<span class="timer-hint">Timer: ' . e(format_duration((int) $step['timer_seconds'])) . '</span>';
            }
            $content .= '</li>';
        }
        $content .= '</ol></section>';
    }
    if ($recipe['source_url'] || $recipe['source_name']) {
        $content .= '<p>Quelle: ';
        if ($recipe['source_name']) {
            $content .= e($recipe['source_name']);
        }
        if ($recipe['source_url']) {
            if ($recipe['source_name']) {
                $content .= ' · ';
            }
            $content .= '<a href="' . e($recipe['source_url']) . '" target="_blank" rel="noopener noreferrer">Originalrezept öffnen</a>';
        }
        $content .= '</p>';
    }
    $content .= '</div>';

    $content .= '<section class="panel"><h2>Vorlieben</h2>';
    if ($data['people'] === []) {
        $content .= '<p class="empty-state">Lege zuerst aktive Personen an.</p>';
    } else {
        $content .= post_form('preferences_save', ['recipe_id' => (string) $recipe['id']]);
        $content .= '<div class="preference-table">';
        foreach ($data['people'] as $person) {
            $rating = $data['ratings'][(string) $person['id']] ?? 'neutral';
            $content .= '<label class="preference-row"><strong>' . e($person['name']) . '</strong><select name="ratings['
                . (int) $person['id'] . ']">';
            foreach (['like' => 'Mag ich', 'neutral' => 'Neutral', 'dislike' => 'Mag ich nicht'] as $value => $label) {
                $content .= '<option value="' . e($value) . '"' . ($rating === $value ? ' selected' : '') . '>'
                    . e($label) . '</option>';
            }
            $content .= '</select></label>';
        }
        $content .= '</div><button type="submit">Alle Vorlieben speichern</button></form>';
    }
    return $content . '</section>';
}

function render_cook(array $data): string
{
    $recipe = $data['recipe'];
    $content = '<p><a href="?page=recipe&amp;id=' . (int) $recipe['id'] . '">← Zur Rezeptansicht</a></p>';
    $content .= '<p class="muted">Jeder Timer startet unabhängig. Laufende Timer bleiben auch beim Seitenwechsel im Browser sichtbar.</p>';
    $content .= '<div class="cook-header"><h2>' . e($recipe['title']) . '</h2><span class="badge">'
        . ($recipe['course'] === 'dessert' ? 'Nachtisch' : 'Hauptgericht') . '</span></div>';
    if ($recipe['steps'] === []) {
        return $content . '<div class="empty-state">Für dieses Rezept sind noch keine Zubereitungsschritte eingetragen.</div>';
    }
    $content .= '<ol class="cook-steps">';
    foreach ($recipe['steps'] as $index => $step) {
        $content .= '<li class="cook-step"><div><strong>Schritt ' . ($index + 1) . '</strong><p>'
            . nl2br(e($step['instruction'])) . '</p></div>';
        if ($step['timer_seconds'] !== null) {
            $content .= '<div class="timer-controls"><span>' . e(format_duration((int) $step['timer_seconds'])) . '</span>';
            $content .= '<button type="button" class="start-timer" data-timer-seconds="' . (int) $step['timer_seconds']
                . '" data-recipe-id="' . (int) $recipe['id'] . '" data-recipe-title="' . e($recipe['title'])
                . '" data-step="' . ($index + 1) . '">Timer starten</button></div>';
        }
        $content .= '</li>';
    }
    return $content . '</ol>';
}

function format_duration(int $seconds): string
{
    $minutes = intdiv($seconds, 60);
    $remainingSeconds = $seconds % 60;
    if ($minutes === 0) {
        return $remainingSeconds . ' Sek.';
    }
    return $remainingSeconds === 0 ? $minutes . ' Min.' : $minutes . ' Min. ' . $remainingSeconds . ' Sek.';
}

function render_page(string $page, array $data, ?string $error = null): void
{
    $title = match ($page) {
        'week' => 'Wochenplan',
        'people' => 'Personen',
        'recipes' => 'Rezepte',
        'recipe-form' => $data['recipe'] === null ? 'Rezept anlegen' : 'Rezept bearbeiten',
        'recipe' => (string) $data['recipe']['title'],
        'cook' => 'Kochen: ' . (string) $data['recipe']['title'],
        default => 'Evermeals',
    };
    $content = match ($page) {
        'week' => render_week($data),
        'people' => render_people($data),
        'recipes' => render_recipes($data),
        'recipe-form' => render_recipe_form($data),
        'recipe' => render_recipe($data),
        'cook' => render_cook($data),
        default => '<div class="empty-state">Seite nicht gefunden.</div>',
    };
    render_layout($title, $content, $error);
}
