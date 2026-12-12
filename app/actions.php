<?php
declare(strict_types=1);

function posted_string(string $key, int $maxLength = 10000): string
{
    $value = $_POST[$key] ?? '';
    if (!is_string($value)) {
        throw new RuntimeException('Ungültige Formulardaten.');
    }
    $value = trim($value);
    if (mb_strlen($value, 'UTF-8') > $maxLength) {
        throw new RuntimeException('Ein Formularfeld ist zu lang.');
    }
    return $value;
}

function require_positive_id(string $key): int
{
    $value = filter_var($_POST[$key] ?? null, FILTER_VALIDATE_INT);
    if ($value === false || $value < 1) {
        throw new RuntimeException('Ungültige Auswahl.');
    }
    return $value;
}

function dessert_enabled(string $date): bool
{
    $statement = db()->prepare('SELECT 1 FROM dessert_days WHERE meal_date = ?');
    $statement->execute([$date]);
    return (bool) $statement->fetchColumn();
}

function upload_recipe_image(): ?array
{
    global $config;
    $file = $_FILES['recipe_image'] ?? null;
    if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if (($file['error'] ?? null) !== UPLOAD_ERR_OK
        || !is_string($file['tmp_name'] ?? null)
        || !is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('Das Bild konnte nicht hochgeladen werden.');
    }

    $reportedSize = filter_var($file['size'] ?? null, FILTER_VALIDATE_INT);
    $maxBytes = (int) ($config['app']['max_image_bytes'] ?? 0);
    $tmpName = $file['tmp_name'];
    $actualSize = filesize($tmpName);
    if ($reportedSize === false || $actualSize === false || $actualSize < 1
        || $reportedSize !== $actualSize || $actualSize > $maxBytes) {
        throw new RuntimeException('Das Bild überschreitet die erlaubte Größe von 5 MB.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmpName);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($allowed[$mime])) {
        throw new RuntimeException('Erlaubt sind JPEG-, PNG- und WebP-Bilder.');
    }
    $imageInfo = @getimagesize($tmpName);
    if ($imageInfo === false || ($imageInfo['mime'] ?? '') !== $mime
        || (int) ($imageInfo[0] ?? 0) < 1 || (int) ($imageInfo[1] ?? 0) < 1
        || (int) $imageInfo[0] * (int) $imageInfo[1] > 40000000) {
        throw new RuntimeException('Die hochgeladene Datei ist kein gültiges Bild.');
    }

    $directory = (string) $config['app']['upload_dir'];
    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Der Bildspeicher ist derzeit nicht verfügbar.');
    }
    if (!is_writable($directory)) {
        throw new RuntimeException('Der Bildspeicher ist derzeit nicht beschreibbar.');
    }
    $realDirectory = realpath($directory);
    $publicDirectory = realpath((string) ($config['app']['public_dir'] ?? ''));
    if ($realDirectory === false || $publicDirectory === false) {
        throw new RuntimeException('Der Bildspeicher ist nicht korrekt konfiguriert.');
    }
    $privateStorageInPublic = (bool) ($config['app']['private_storage_in_public'] ?? false)
        || basename(dirname(__DIR__)) === '_private';
    if ($privateStorageInPublic) {
        $privateDirectory = realpath((string) ($config['app']['private_dir'] ?? dirname(__DIR__)));
        if ($privateDirectory === false
            || basename($privateDirectory) !== '_private'
            || dirname($privateDirectory) !== $publicDirectory
            || !str_starts_with($realDirectory . DIRECTORY_SEPARATOR, $privateDirectory . DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('Der Bildspeicher muss im geschützten privaten App-Ordner liegen.');
        }
    } elseif (str_starts_with($realDirectory . DIRECTORY_SEPARATOR, $publicDirectory . DIRECTORY_SEPARATOR)) {
        throw new RuntimeException('Der Bildspeicher muss außerhalb des Webverzeichnisses liegen.');
    }
    if (!chmod($realDirectory, 0700)) {
        throw new RuntimeException('Der Bildspeicher kann nicht sicher geschützt werden.');
    }

    $storedName = bin2hex(random_bytes(32)) . '.' . $allowed[$mime];
    $target = $realDirectory . DIRECTORY_SEPARATOR . $storedName;
    if (!move_uploaded_file($tmpName, $target)) {
        throw new RuntimeException('Das Bild konnte nicht gespeichert werden.');
    }
    if (!chmod($target, 0600)) {
        if (!unlink($target)) {
            error_log('Evermeals could not remove an image with unsafe file permissions.');
        }
        throw new RuntimeException('Die Bilddatei konnte nicht sicher geschützt werden.');
    }

    return [
        'stored_name' => $storedName,
        'mime_type' => $mime,
        'size_bytes' => (int) $actualSize,
        'path' => $target,
    ];
}

function handle_post(): void
{
    verify_csrf();
    $action = $_POST['action'] ?? '';
    if (!is_string($action)) {
        throw new RuntimeException('Ungültige Aktion.');
    }

    switch ($action) {
        case 'person_save':
            $rawId = $_POST['person_id'] ?? '';
            $id = $rawId === '' ? 0 : filter_var($rawId, FILTER_VALIDATE_INT);
            if ($id === false || $id < 0) {
                throw new RuntimeException('Ungültige Person.');
            }
            $name = posted_string('name', 100);
            if ($name === '') {
                throw new RuntimeException('Bitte gib einen Namen ein.');
            }
            if ($id > 0) {
                $statement = db()->prepare('UPDATE people SET name = ? WHERE id = ?');
                $statement->execute([$name, $id]);
                if ($statement->rowCount() === 0 && !person_exists($id)) {
                    throw new RuntimeException('Die Person wurde nicht gefunden.');
                }
            } else {
                $statement = db()->prepare('INSERT INTO people (name) VALUES (?)');
                $statement->execute([$name]);
            }
            flash('Person gespeichert.');
            redirect('?page=people');

        case 'person_toggle':
            $id = require_positive_id('person_id');
            $statement = db()->prepare('UPDATE people SET active = 1 - active WHERE id = ?');
            $statement->execute([$id]);
            if ($statement->rowCount() !== 1) {
                throw new RuntimeException('Die Person wurde nicht gefunden.');
            }
            flash('Personenstatus geändert.');
            redirect('?page=people');

        case 'attendance_save':
            $date = posted_string('date', 10);
            if (!valid_iso_date($date)) {
                throw new RuntimeException('Ungültiges Datum.');
            }
            $attendance = $_POST['attendance'] ?? [];
            if (isset($_POST['mark_all_present']) && $_POST['mark_all_present'] === '1') {
                $attendance = [];
                foreach (active_people() as $person) {
                    $attendance[(string) $person['id']] = 'present';
                }
            }
            if (!is_array($attendance)) {
                throw new RuntimeException('Ungültige Anwesenheitsdaten.');
            }
            $pdo = db();
            try {
                $pdo->beginTransaction();
                $statement = $pdo->prepare(
                    'INSERT INTO attendance (person_id, attendance_date, status) VALUES (?, ?, ?)
                     ON DUPLICATE KEY UPDATE status = VALUES(status)'
                );
                $personCheck = $pdo->prepare('SELECT id FROM people WHERE id = ? AND active = 1');
                foreach ($attendance as $personId => $status) {
                    $personId = filter_var($personId, FILTER_VALIDATE_INT);
                    if ($personId === false || !in_array($status, ['present', 'absent', 'undecided'], true)) {
                        throw new RuntimeException('Ungültige Anwesenheitsauswahl.');
                    }
                    $personCheck->execute([$personId]);
                    if (!$personCheck->fetchColumn()) {
                        continue;
                    }
                    $statement->execute([$personId, $date, $status]);
                }
                $pdo->commit();
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }
            flash('Anwesenheit gespeichert.');
            redirect('?page=week&week=' . rawurlencode($date));

        case 'weekly_attendance_save':
            $weeklyAttendance = $_POST['weekly_attendance'] ?? [];
            if (!is_array($weeklyAttendance) || count($weeklyAttendance) > 7) {
                throw new RuntimeException('Ungültige wiederkehrende Anwesenheit.');
            }
            $peopleById = [];
            foreach (active_people() as $person) {
                $peopleById[(string) $person['id']] = true;
            }
            $validated = [];
            foreach ($weeklyAttendance as $weekday => $dayPeople) {
                $weekday = filter_var($weekday, FILTER_VALIDATE_INT);
                if ($weekday === false || $weekday < 1 || $weekday > 7 || !is_array($dayPeople)) {
                    throw new RuntimeException('Ungültiger Wochentag.');
                }
                foreach ($dayPeople as $personId => $status) {
                    $personId = filter_var($personId, FILTER_VALIDATE_INT);
                    if ($personId === false
                        || !isset($peopleById[(string) $personId])
                        || !in_array($status, ['present', 'absent', 'undecided'], true)) {
                        throw new RuntimeException('Ungültige wiederkehrende Anwesenheitsauswahl.');
                    }
                    $validated[] = [(int) $weekday, $personId, $status];
                }
            }
            $pdo = db();
            try {
                $pdo->beginTransaction();
                $pdo->exec('DELETE FROM weekly_attendance');
                $insert = $pdo->prepare(
                    'INSERT INTO weekly_attendance (weekday, person_id, status) VALUES (?, ?, ?)'
                );
                foreach ($validated as $row) {
                    $insert->execute($row);
                }
                $pdo->commit();
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }
            flash('Wiederkehrende Anwesenheit gespeichert. Datumsbezogene Angaben bleiben davon unberührt.');
            redirect('?page=week');

        case 'recipe_save':
            save_recipe();

        case 'recipe_toggle':
            $id = require_positive_id('recipe_id');
            $statement = db()->prepare('UPDATE recipes SET active = 1 - active WHERE id = ?');
            $statement->execute([$id]);
            if ($statement->rowCount() !== 1) {
                throw new RuntimeException('Das Rezept wurde nicht gefunden.');
            }
            flash('Rezeptstatus geändert.');
            redirect('?page=recipes');

        case 'preferences_save':
            $recipeId = require_positive_id('recipe_id');
            $ratings = $_POST['ratings'] ?? [];
            if (!is_array($ratings)) {
                throw new RuntimeException('Ungültige Vorlieben.');
            }
            $activeIds = array_fill_keys(array_map(
                static fn(array $person): string => (string) $person['id'],
                active_people()
            ), true);
            $validatedRatings = [];
            foreach ($ratings as $personId => $rating) {
                $personId = filter_var($personId, FILTER_VALIDATE_INT);
                if ($personId === false
                    || !isset($activeIds[(string) $personId])
                    || !in_array($rating, ['like', 'neutral', 'dislike'], true)) {
                    throw new RuntimeException('Ungültige Vorliebe.');
                }
                $validatedRatings[] = [$personId, $recipeId, $rating];
            }
            $pdo = db();
            try {
                $pdo->beginTransaction();
                $statement = $pdo->prepare(
                    'INSERT INTO preferences (person_id, recipe_id, rating) VALUES (?, ?, ?)
                     ON DUPLICATE KEY UPDATE rating = VALUES(rating)'
                );
                foreach ($validatedRatings as $rating) {
                    $statement->execute($rating);
                }
                $pdo->commit();
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }
            flash('Alle Vorlieben gespeichert.');
            redirect('?page=recipe&id=' . $recipeId);

        case 'plan_save':
            save_plan();

        case 'mark_cooked':
            mark_cooked();

        case 'meal_plan_remove':
            remove_meal_plan();

        case 'dessert_day_toggle':
            $date = posted_string('meal_date', 10);
            if (!valid_iso_date($date)) {
                throw new RuntimeException('Ungültiges Datum.');
            }
            $enabled = isset($_POST['enabled']) && $_POST['enabled'] === '1';
            $pdo = db();
            try {
                $pdo->beginTransaction();
                if ($enabled) {
                    $statement = $pdo->prepare(
                        'INSERT INTO dessert_days (meal_date) VALUES (?) ON DUPLICATE KEY UPDATE meal_date = VALUES(meal_date)'
                    );
                    $statement->execute([$date]);
                } else {
                    $hasPlan = $pdo->prepare(
                        'SELECT status FROM meal_plans WHERE meal_date = ? AND course = \'dessert\' FOR UPDATE'
                    );
                    $hasPlan->execute([$date]);
                    $planStatus = $hasPlan->fetchColumn();
                    if ($planStatus === 'cooked') {
                        throw new RuntimeException('Ein als gekocht markierter Nachtisch bleibt Teil der Kochhistorie und verhindert das Deaktivieren dieses Tages.');
                    }
                    if ($planStatus === 'planned') {
                        $pdo->prepare('DELETE FROM meal_plans WHERE meal_date = ? AND course = \'dessert\'')
                            ->execute([$date]);
                    }
                    $pdo->prepare('DELETE FROM dessert_days WHERE meal_date = ?')->execute([$date]);
                }
                $pdo->commit();
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }
            if (isset($_POST['enabled']) && $_POST['enabled'] === '1') {
                flash('Nachtischplanung für diesen Tag aktiviert.');
            } else {
                flash(($planStatus ?? null) === 'planned'
                    ? 'Nachtischplanung deaktiviert und der ungekochte Planeintrag entfernt.'
                    : 'Nachtischplanung für diesen Tag deaktiviert.');
            }
            redirect('?page=week&week=' . rawurlencode($date));

        case 'recipe_delete':
            delete_recipe();

        default:
            throw new RuntimeException('Unbekannte Aktion.');
    }
}

function person_exists(int $id): bool
{
    $statement = db()->prepare('SELECT 1 FROM people WHERE id = ?');
    $statement->execute([$id]);
    return (bool) $statement->fetchColumn();
}

function save_recipe(): never
{
    $rawId = $_POST['recipe_id'] ?? '';
    $id = $rawId === '' ? 0 : filter_var($rawId, FILTER_VALIDATE_INT);
    if ($id === false || $id < 0) {
        throw new RuntimeException('Ungültiges Rezept.');
    }
    $title = posted_string('title', 180);
    $description = posted_string('description', 10000);
    $course = posted_string('course', 10);
    $sourceName = posted_string('source_name', 180);
    $sourceUrl = posted_string('source_url', 2048);
    $servingsValue = posted_string('servings', 4);
    $removeImage = ($_POST['remove_image'] ?? '') === '1';
    $servings = $servingsValue === '' ? null : filter_var($servingsValue, FILTER_VALIDATE_INT);
    if ($title === '' || !in_array($course, ['main', 'dessert'], true)) {
        throw new RuntimeException('Bitte prüfe Titel und Rezeptart.');
    }
    if ($servingsValue !== '' && ($servings === false || $servings < 1 || $servings > 1000)) {
        throw new RuntimeException('Die Portionsangabe muss zwischen 1 und 1000 liegen.');
    }
    $existingDessert = false;
    if ($id > 0) {
        $existingCourse = db()->prepare('SELECT course FROM recipes WHERE id = ?');
        $existingCourse->execute([$id]);
        $existingDessert = $existingCourse->fetchColumn() === 'dessert';
    }
    if ($sourceUrl !== '') {
        $parts = parse_url($sourceUrl);
        if (filter_var($sourceUrl, FILTER_VALIDATE_URL) === false
            || !is_array($parts)
            || !in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)) {
            throw new RuntimeException('Die Quelle muss eine gültige HTTP- oder HTTPS-Adresse sein.');
        }
    }

    $ingredientNames = $_POST['ingredient_name'] ?? [];
    $ingredientQuantities = $_POST['ingredient_quantity'] ?? [];
    $ingredientUnits = $_POST['ingredient_unit'] ?? [];
    $stepInstructions = $_POST['step_instruction'] ?? [];
    $stepTimers = $_POST['step_timer_minutes'] ?? [];
    $tagsInput = posted_string('tags', 1000);
    foreach ([$ingredientNames, $ingredientQuantities, $ingredientUnits, $stepInstructions, $stepTimers] as $rows) {
        if (!is_array($rows) || count($rows) > 40) {
            throw new RuntimeException('Zu viele oder ungültige Zutaten/Schritte.');
        }
    }

    $ingredients = [];
    foreach ($ingredientNames as $index => $rawName) {
        if (!is_string($rawName)) {
            throw new RuntimeException('Ungültige Zutat.');
        }
        $name = trim($rawName);
        foreach ([$ingredientQuantities[$index] ?? '', $ingredientUnits[$index] ?? ''] as $value) {
            if (!is_string($value)) {
                throw new RuntimeException('Ungültige Zutatenangaben.');
            }
        }
        $quantityRaw = trim($ingredientQuantities[$index] ?? '');
        $unit = trim($ingredientUnits[$index] ?? '');
        if ($name === '' && $quantityRaw === '' && $unit === '') {
            continue;
        }
        if ($name === '' || mb_strlen($name, 'UTF-8') > 180 || mb_strlen($unit, 'UTF-8') > 60) {
            throw new RuntimeException('Bitte vervollständige die Zutatenangaben.');
        }
        $quantity = normalize_ingredient_quantity($quantityRaw);
        $ingredients[] = [$name, $quantity, $unit !== '' ? $unit : null];
    }

    $steps = [];
    foreach ($stepInstructions as $index => $rawInstruction) {
        if (!is_string($rawInstruction)) {
            throw new RuntimeException('Ungültiger Zubereitungsschritt.');
        }
        $instruction = trim($rawInstruction);
        $timerValue = $stepTimers[$index] ?? '';
        if (!is_string($timerValue)) {
            throw new RuntimeException('Ungültige Timerangabe.');
        }
        $timerRaw = trim($timerValue);
        if ($instruction === '' && $timerRaw === '') {
            continue;
        }
        if ($instruction === '' || mb_strlen($instruction, 'UTF-8') > 4000) {
            throw new RuntimeException('Jeder Timer benötigt einen zugehörigen Schritt.');
        }
        $timer = null;
        if ($timerRaw !== '') {
            if (!is_numeric($timerRaw) || (float) $timerRaw < 0.1 || (float) $timerRaw > 1440) {
                throw new RuntimeException('Timer müssen zwischen 0,1 und 1440 Minuten liegen.');
            }
            $timer = (int) round((float) $timerRaw * 60);
        }
        $steps[] = [$instruction, $timer];
    }

    $tags = [];
    foreach (explode(',', $tagsInput) as $tag) {
        $tag = trim($tag);
        if ($tag !== '') {
            if (mb_strlen($tag, 'UTF-8') > 60) {
                throw new RuntimeException('Ein Tag darf höchstens 60 Zeichen lang sein.');
            }
            $tags[mb_strtolower($tag, 'UTF-8')] = $tag;
        }
    }
    $tags = array_values($tags);

    $pdo = db();
    $uploadedImage = upload_recipe_image();
    $newImagePath = $uploadedImage['path'] ?? null;
    $oldImage = null;
    try {
        $pdo->beginTransaction();
        if ($id > 0) {
            $check = $pdo->prepare('SELECT id FROM recipes WHERE id = ?');
            $check->execute([$id]);
            if (!$check->fetchColumn()) {
                throw new RuntimeException('Das Rezept wurde nicht gefunden.');
            }
            $statement = $pdo->prepare(
                'UPDATE recipes SET title = ?, description = ?, servings = ?, course = ?,
                 source_name = ?, source_url = ? WHERE id = ?'
            );
            $statement->execute([
                $title, $description, $servings ?: null, $course,
                $sourceName !== '' ? $sourceName : null,
                $sourceUrl !== '' ? $sourceUrl : null,
                $id,
            ]);
        } else {
            $statement = $pdo->prepare(
                'INSERT INTO recipes (title, description, servings, course, source_name, source_url)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $statement->execute([
                $title, $description, $servings ?: null, $course,
                $sourceName !== '' ? $sourceName : null,
                $sourceUrl !== '' ? $sourceUrl : null,
            ]);
            $id = (int) $pdo->lastInsertId();
        }

        foreach (['ingredients', 'recipe_steps', 'recipe_tags'] as $table) {
            $delete = $pdo->prepare('DELETE FROM ' . $table . ' WHERE recipe_id = ?');
            $delete->execute([$id]);
        }
        $insertIngredient = $pdo->prepare(
            'INSERT INTO ingredients (recipe_id, sort_order, name, quantity, unit)
             VALUES (?, ?, ?, ?, ?)'
        );
        foreach ($ingredients as $index => $ingredient) {
            $insertIngredient->execute([$id, $index, ...$ingredient]);
        }
        $insertStep = $pdo->prepare(
            'INSERT INTO recipe_steps (recipe_id, sort_order, instruction, timer_seconds)
             VALUES (?, ?, ?, ?)'
        );
        foreach ($steps as $index => $step) {
            $insertStep->execute([$id, $index, ...$step]);
        }
        foreach ($tags as $tag) {
            $pdo->prepare('INSERT INTO tags (name) VALUES (?) ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)')
                ->execute([$tag]);
            $tagId = (int) $pdo->lastInsertId();
            $pdo->prepare('INSERT INTO recipe_tags (recipe_id, tag_id) VALUES (?, ?)')
                ->execute([$id, $tagId]);
        }

        if ($uploadedImage !== null) {
            $oldQuery = $pdo->prepare('SELECT stored_name FROM recipe_images WHERE recipe_id = ?');
            $oldQuery->execute([$id]);
            $oldImage = $oldQuery->fetchColumn() ?: null;
            $imageStatement = $pdo->prepare(
                'INSERT INTO recipe_images (recipe_id, stored_name, mime_type, size_bytes)
                 VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE stored_name = VALUES(stored_name),
                    mime_type = VALUES(mime_type), size_bytes = VALUES(size_bytes)'
            );
            $imageStatement->execute([$id, $uploadedImage['stored_name'], $uploadedImage['mime_type'], $uploadedImage['size_bytes']]);
        } elseif ($removeImage) {
            $oldQuery = $pdo->prepare('SELECT stored_name FROM recipe_images WHERE recipe_id = ?');
            $oldQuery->execute([$id]);
            $oldImage = $oldQuery->fetchColumn() ?: null;
            $pdo->prepare('DELETE FROM recipe_images WHERE recipe_id = ?')->execute([$id]);
        }

        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($newImagePath !== null && is_file($newImagePath)) {
            if (!unlink($newImagePath)) {
                error_log('Evermeals could not remove an uncommitted recipe image.');
            }
        }
        throw $exception;
    }

    if (is_string($oldImage) && $oldImage !== '' && ($uploadedImage !== null || $removeImage)) {
        $oldPath = rtrim((string) $GLOBALS['config']['app']['upload_dir'], DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR . basename($oldImage);
        if (is_file($oldPath)) {
            if (!unlink($oldPath)) {
                error_log('Evermeals could not remove a replaced recipe image.');
            }
        }
    }
    flash('Rezept gespeichert.');
    redirect('?page=recipe&id=' . $id);
}

function save_plan(): never
{
    $date = posted_string('meal_date', 10);
    $course = posted_string('course', 10);
    $recipeId = require_positive_id('recipe_id');
    if (!valid_iso_date($date) || !in_array($course, ['main', 'dessert'], true)) {
        throw new RuntimeException('Ungültiger Essensplan.');
    }
    if ($course === 'dessert' && !dessert_enabled($date)) {
        throw new RuntimeException('Aktiviere zuerst die Nachtischplanung für diesen Tag.');
    }
    $recipeCheck = db()->prepare('SELECT course FROM recipes WHERE id = ? AND active = 1');
    $recipeCheck->execute([$recipeId]);
    if ($recipeCheck->fetchColumn() !== $course) {
        throw new RuntimeException('Das ausgewählte Rezept passt nicht zu dieser Essensart.');
    }

    $pdo = db();
    try {
        $pdo->beginTransaction();
        $existing = $pdo->prepare(
            'SELECT status FROM meal_plans WHERE meal_date = ? AND course = ? FOR UPDATE'
        );
        $existing->execute([$date, $course]);
        $existingPlan = $existing->fetch();
        if ($existingPlan && $existingPlan['status'] === 'cooked') {
            throw new RuntimeException('Ein als gekocht markierter Eintrag kann nicht überschrieben werden.');
        }
        $statement = $pdo->prepare(
            'INSERT INTO meal_plans (meal_date, course, recipe_id) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE recipe_id = VALUES(recipe_id), status = \'planned\''
        );
        $statement->execute([$date, $course, $recipeId]);
        $planLookup = $pdo->prepare(
            'SELECT id FROM meal_plans WHERE meal_date = ? AND course = ? FOR UPDATE'
        );
        $planLookup->execute([$date, $course]);
        $planId = (int) $planLookup->fetchColumn();
        if ($planId < 1) {
            throw new RuntimeException('Der Essensplaneintrag konnte nicht gespeichert werden.');
        }
        $historyCheck = $pdo->prepare(
            'SELECT recipe_id FROM cooking_history WHERE meal_plan_id = ? FOR UPDATE'
        );
        $historyCheck->execute([$planId]);
        $historyRecipeId = $historyCheck->fetchColumn();
        if ($historyRecipeId === false || (int) $historyRecipeId !== $recipeId) {
            $historyStatement = $pdo->prepare(
                'INSERT INTO cooking_history (recipe_id, cooked_at, meal_plan_id) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE recipe_id = VALUES(recipe_id), cooked_at = VALUES(cooked_at)'
            );
            $historyStatement->execute([$recipeId, date('Y-m-d H:i:s'), $planId]);
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
    flash('Essensplan gespeichert; die Kochhistorie wurde aktualisiert.');
    redirect('?page=week&week=' . rawurlencode($date));
}

function delete_recipe(): never
{
    $recipeId = require_positive_id('recipe_id');
    $pdo = db();
    $storedImage = null;
    try {
        $pdo->beginTransaction();
        $recipeCheck = $pdo->prepare('SELECT id FROM recipes WHERE id = ? FOR UPDATE');
        $recipeCheck->execute([$recipeId]);
        if (!$recipeCheck->fetchColumn()) {
            throw new RuntimeException('Das Rezept wurde nicht gefunden.');
        }

        $references = $pdo->prepare(
            'SELECT
                EXISTS(SELECT 1 FROM meal_plans WHERE recipe_id = ?) AS has_plan,
                EXISTS(SELECT 1 FROM cooking_history WHERE recipe_id = ?) AS has_history'
        );
        $references->execute([$recipeId, $recipeId]);
        $usage = $references->fetch();
        if ((int) $usage['has_plan'] === 1 || (int) $usage['has_history'] === 1) {
            throw new RuntimeException(
                'Dieses Rezept ist in einem Essensplan oder der Kochhistorie gespeichert. '
                . 'Deaktiviere es stattdessen, damit die Historie erhalten bleibt.'
            );
        }

        $imageQuery = $pdo->prepare('SELECT stored_name FROM recipe_images WHERE recipe_id = ?');
        $imageQuery->execute([$recipeId]);
        $storedImage = $imageQuery->fetchColumn() ?: null;
        $delete = $pdo->prepare('DELETE FROM recipes WHERE id = ?');
        $delete->execute([$recipeId]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    if (is_string($storedImage) && preg_match('/\A[a-f0-9]{64}\.(jpg|png|webp)\z/', $storedImage)) {
        $imagePath = rtrim((string) $GLOBALS['config']['app']['upload_dir'], DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR . $storedImage;
        if (is_file($imagePath) && !unlink($imagePath)) {
            error_log('Evermeals could not remove a deleted recipe image.');
        }
    }

    flash('Rezept und zugehörige Vorlieben, Zutaten und Schritte wurden gelöscht.');
    redirect('?page=recipes');
}

function remove_meal_plan(): never
{
    $planId = require_positive_id('plan_id');
    $returnDate = posted_string('week', 10);
    if (!valid_iso_date($returnDate)) {
        $returnDate = date('Y-m-d');
    }

    $pdo = db();
    try {
        $pdo->beginTransaction();
        $planQuery = $pdo->prepare('SELECT status FROM meal_plans WHERE id = ? FOR UPDATE');
        $planQuery->execute([$planId]);
        $status = $planQuery->fetchColumn();
        if ($status !== 'planned') {
            throw new RuntimeException('Der Eintrag wurde nicht gefunden oder ist bereits als gekocht markiert.');
        }
        $pdo->prepare('DELETE FROM cooking_history WHERE meal_plan_id = ?')->execute([$planId]);
        $delete = $pdo->prepare('DELETE FROM meal_plans WHERE id = ? AND status = \'planned\'');
        $delete->execute([$planId]);
        if ($delete->rowCount() !== 1) {
            throw new RuntimeException('Der Planeintrag konnte nicht entfernt werden.');
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
    flash('Der Planeintrag und seine automatische Kochhistorie wurden entfernt.');
    redirect('?page=week&week=' . rawurlencode($returnDate));
}

function mark_cooked(): never
{
    $planId = require_positive_id('plan_id');
    $returnDate = posted_string('week', 10);
    if (!valid_iso_date($returnDate)) {
        $returnDate = date('Y-m-d');
    }
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $query = $pdo->prepare('SELECT id, recipe_id, status FROM meal_plans WHERE id = ? FOR UPDATE');
        $query->execute([$planId]);
        $plan = $query->fetch();
        if (!$plan) {
            throw new RuntimeException('Der Essensplaneintrag wurde nicht gefunden.');
        }
        if ($plan['status'] !== 'cooked') {
            $pdo->prepare('UPDATE meal_plans SET status = \'cooked\' WHERE id = ?')->execute([$planId]);
            $pdo->prepare(
                'INSERT INTO cooking_history (recipe_id, cooked_at, meal_plan_id) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE recipe_id = VALUES(recipe_id), cooked_at = VALUES(cooked_at)'
            )->execute([$plan['recipe_id'], date('Y-m-d H:i:s'), $planId]);
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
    flash('Als gekocht markiert; die Kochhistorie wurde gespeichert.');
    redirect('?page=week&week=' . rawurlencode($returnDate));
}
