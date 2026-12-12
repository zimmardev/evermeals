<?php
declare(strict_types=1);

function active_people(): array
{
    return db()->query('SELECT id, name FROM people WHERE active = 1 ORDER BY name, id')->fetchAll();
}

function active_recipes(?string $course = null): array
{
    if ($course === null) {
        return db()->query(
            'SELECT id, title, course FROM recipes WHERE active = 1 ORDER BY course, title, id'
        )->fetchAll();
    }
    $statement = db()->prepare(
        'SELECT id, title, course FROM recipes WHERE active = 1 AND course = ? ORDER BY title, id'
    );
    $statement->execute([$course]);
    return $statement->fetchAll();
}

function load_recipe(int $id): ?array
{
    $statement = db()->prepare('SELECT * FROM recipes WHERE id = ?');
    $statement->execute([$id]);
    $recipe = $statement->fetch();
    if (!$recipe) {
        return null;
    }
    $recipe['ingredients'] = db()->prepare(
        'SELECT * FROM ingredients WHERE recipe_id = ? ORDER BY sort_order, id'
    );
    $recipe['ingredients']->execute([$id]);
    $recipe['ingredients'] = $recipe['ingredients']->fetchAll();

    $recipe['steps'] = db()->prepare(
        'SELECT * FROM recipe_steps WHERE recipe_id = ? ORDER BY sort_order, id'
    );
    $recipe['steps']->execute([$id]);
    $recipe['steps'] = $recipe['steps']->fetchAll();

    $tags = db()->prepare(
        'SELECT t.name FROM tags t JOIN recipe_tags rt ON rt.tag_id = t.id
         WHERE rt.recipe_id = ? ORDER BY t.name'
    );
    $tags->execute([$id]);
    $recipe['tags'] = $tags->fetchAll(PDO::FETCH_COLUMN);

    $image = db()->prepare('SELECT id FROM recipe_images WHERE recipe_id = ?');
    $image->execute([$id]);
    $recipe['image_id'] = $image->fetchColumn() ?: null;
    return $recipe;
}

function load_week(string $date): array
{
    $dates = week_dates($date);
    $from = $dates[0]->format('Y-m-d');
    $to = $dates[6]->format('Y-m-d');
    $people = active_people();

    $attendanceQuery = db()->prepare(
        'SELECT person_id, attendance_date, status FROM attendance
         WHERE attendance_date BETWEEN ? AND ?'
    );
    $attendanceQuery->execute([$from, $to]);
    $attendance = [];
    foreach ($attendanceQuery->fetchAll() as $row) {
        $attendance[$row['attendance_date']][(string) $row['person_id']] = $row['status'];
    }

    $weeklyQuery = db()->query(
        'SELECT weekday, person_id, status FROM weekly_attendance'
    );
    $weeklyAttendance = [];
    foreach ($weeklyQuery->fetchAll() as $row) {
        $weeklyAttendance[(int) $row['weekday']][(string) $row['person_id']] = $row['status'];
    }

    $plansQuery = db()->prepare(
        'SELECT mp.id AS plan_id, mp.meal_date, mp.course, mp.status, r.id AS recipe_id,
                r.title, r.active
         FROM meal_plans mp JOIN recipes r ON r.id = mp.recipe_id
         WHERE mp.meal_date BETWEEN ? AND ?'
    );
    $plansQuery->execute([$from, $to]);
    $plans = [];
    foreach ($plansQuery->fetchAll() as $plan) {
        $plans[$plan['meal_date']][$plan['course']] = $plan;
    }

    $dessertDaysQuery = db()->prepare(
        'SELECT meal_date FROM dessert_days WHERE meal_date BETWEEN ? AND ?'
    );
    $dessertDaysQuery->execute([$from, $to]);
    $dessertDays = array_fill_keys($dessertDaysQuery->fetchAll(PDO::FETCH_COLUMN), true);

    $recipesQuery = db()->prepare(
        'SELECT r.id, r.title
         FROM recipes r
         WHERE r.active = 1 AND r.course = ?
         ORDER BY r.title, r.id'
    );
    $recipesByCourse = ['main' => [], 'dessert' => []];
    foreach (['main', 'dessert'] as $course) {
        $recipesQuery->execute([$course]);
        $recipesByCourse[$course] = $recipesQuery->fetchAll();
    }
    $historyQuery = db()->prepare(
        'SELECT ch.recipe_id, DATE(ch.cooked_at) AS cooked_on
         FROM cooking_history ch
         JOIN recipes r ON r.id = ch.recipe_id
         WHERE r.active = 1 AND ch.cooked_at < DATE_ADD(?, INTERVAL 1 DAY)
         ORDER BY ch.recipe_id, ch.cooked_at DESC'
    );
    $historyQuery->execute([$to]);
    $cookedDatesByRecipe = [];
    foreach ($historyQuery->fetchAll() as $history) {
        $cookedDatesByRecipe[(string) $history['recipe_id']][] = $history['cooked_on'];
    }
    $ratingQuery = db()->query(
        'SELECT p.recipe_id, p.person_id, p.rating
         FROM preferences p JOIN recipes r ON r.id = p.recipe_id
         WHERE r.active = 1'
    );
    $ratingsByRecipe = [];
    foreach ($ratingQuery->fetchAll() as $rating) {
        $ratingsByRecipe[(string) $rating['recipe_id']][(string) $rating['person_id']] = $rating['rating'];
    }
    foreach ($recipesByCourse as $course => $courseRecipes) {
        foreach ($courseRecipes as &$recipe) {
            $recipe['preferences'] = $ratingsByRecipe[(string) $recipe['id']] ?? [];
            $recipe['cooked_dates'] = $cookedDatesByRecipe[(string) $recipe['id']] ?? [];
        }
        unset($recipe);
        $recipesByCourse[$course] = $courseRecipes;
    }

    $days = [];
    foreach ($dates as $dateObject) {
        $dateKey = $dateObject->format('Y-m-d');
        $weekdayNumber = (int) $dateObject->format('N');
        $dayAttendance = [];
        $presentIds = [];
        $hasUndecided = false;
        foreach ($people as $person) {
            $personId = (string) $person['id'];
            $status = resolve_attendance_status(
                $attendance[$dateKey][$personId] ?? null,
                $weeklyAttendance[$weekdayNumber][$personId] ?? null
            );
            $dayAttendance[$personId] = $status;
            if ($status === 'present') {
                $presentIds[] = $personId;
            }
            if ($status === 'undecided') {
                $hasUndecided = true;
            }
        }

        $likedSuggestions = ['main' => [], 'dessert' => []];
        if ($presentIds !== []) {
            foreach (['main', 'dessert'] as $course) {
                $likedSuggestions[$course] = rank_recipes_by_preferences(
                    $recipesByCourse[$course],
                    $presentIds,
                    $dateKey
                );
            }
        }

        $days[$dateKey] = [
            'date' => $dateObject,
            'attendance' => $dayAttendance,
            'has_undecided' => $hasUndecided,
            'present_count' => count($presentIds),
            'plans' => $plans[$dateKey] ?? [],
            'dessert_enabled' => isset($dessertDays[$dateKey]),
            'liked_suggestions' => $likedSuggestions,
        ];
    }

    return [
        'days' => $days,
        'people' => $people,
        'weekly_attendance' => $weeklyAttendance,
        'all_recipes' => active_recipes(),
        'week_start' => $from,
    ];
}

function page_data(string $page): array
{
    if ($page === 'week') {
        $date = $_GET['week'] ?? date('Y-m-d');
        if (!is_string($date) || !valid_iso_date($date)) {
            $date = date('Y-m-d');
        }
        return load_week($date);
    }
    if ($page === 'people') {
        return [
            'people' => db()->query('SELECT id, name, active FROM people ORDER BY active DESC, name, id')->fetchAll(),
        ];
    }
    if ($page === 'recipes') {
        $search = $_GET['q'] ?? '';
        if (!is_string($search)) {
            $search = '';
        }
        $search = mb_substr(trim($search), 0, 100, 'UTF-8');
        $course = $_GET['course'] ?? 'all';
        if (!is_string($course) || !in_array($course, ['all', 'main', 'dessert'], true)) {
            $course = 'all';
        }
        $courseWhere = $course === 'all' ? '' : ' AND r.course = ?';
        $statement = db()->prepare(
            'SELECT r.id, r.title, r.course, r.active,
                    (SELECT GROUP_CONCAT(t.name ORDER BY t.name SEPARATOR \', \')
                     FROM recipe_tags rt JOIN tags t ON t.id = rt.tag_id WHERE rt.recipe_id = r.id) AS tags
             FROM recipes r
             WHERE (? = \'\' OR r.title LIKE ? OR r.description LIKE ?
                    OR EXISTS (SELECT 1 FROM ingredients i WHERE i.recipe_id = r.id AND i.name LIKE ?)
                    OR EXISTS (SELECT 1 FROM recipe_tags rt JOIN tags t ON t.id = rt.tag_id
                               WHERE rt.recipe_id = r.id AND t.name LIKE ?))
             ' . $courseWhere . '
             ORDER BY r.active DESC, r.course, r.title, r.id'
        );
        $like = '%' . $search . '%';
        $parameters = [$search, $like, $like, $like, $like];
        if ($course !== 'all') {
            $parameters[] = $course;
        }
        $statement->execute($parameters);
        return ['recipes' => $statement->fetchAll(), 'search' => $search, 'course' => $course];
    }
    if ($page === 'recipe' || $page === 'cook') {
        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            throw new RuntimeException('Dieses Rezept wurde nicht gefunden.');
        }
        $recipe = load_recipe($id);
        if ($recipe === null) {
            throw new RuntimeException('Dieses Rezept wurde nicht gefunden.');
        }
        $preferences = db()->prepare(
            'SELECT person_id, rating FROM preferences WHERE recipe_id = ?'
        );
        $preferences->execute([$id]);
        $ratings = [];
        foreach ($preferences->fetchAll() as $preference) {
            $ratings[(string) $preference['person_id']] = $preference['rating'];
        }
        return [
            'recipe' => $recipe,
            'people' => active_people(),
            'ratings' => $ratings,
            'page' => $page,
        ];
    }
    if ($page === 'recipe-form') {
        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        $recipe = null;
        if ($id !== false && $id > 0) {
            $recipe = load_recipe($id);
            if ($recipe === null) {
                throw new RuntimeException('Dieses Rezept wurde nicht gefunden.');
            }
        }
        return ['recipe' => $recipe];
    }

    throw new RuntimeException('Die angeforderte Seite wurde nicht gefunden.');
}

function serve_recipe_image(int $id): never
{
    global $config;
    $statement = db()->prepare(
        'SELECT stored_name, mime_type FROM recipe_images WHERE recipe_id = ?'
    );
    $statement->execute([$id]);
    $image = $statement->fetch();
    if (!$image || !preg_match('/\A[a-f0-9]{64}\.(jpg|png|webp)\z/', $image['stored_name'])) {
        http_response_code(404);
        exit;
    }
    $path = rtrim((string) $config['app']['upload_dir'], DIRECTORY_SEPARATOR)
        . DIRECTORY_SEPARATOR . $image['stored_name'];
    if (!is_file($path) || !is_readable($path)) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: ' . $image['mime_type']);
    header('Content-Length: ' . (string) filesize($path));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store, private');
    readfile($path);
    exit;
}
