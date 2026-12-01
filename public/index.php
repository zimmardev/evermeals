<?php
declare(strict_types=1);

try {
    $restrictedAppDirectory = __DIR__ . '/_private/app';
    $appDirectory = is_file($restrictedAppDirectory . '/bootstrap.php')
        ? $restrictedAppDirectory
        : dirname(__DIR__) . '/app';

    require $appDirectory . '/bootstrap.php';
    require $appDirectory . '/domain.php';
    require $appDirectory . '/actions.php';
    require $appDirectory . '/pages.php';
    require $appDirectory . '/views.php';

    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Cache-Control: no-store, private');
    header("Content-Security-Policy: default-src 'self'; img-src 'self'; style-src 'self'; script-src 'self'; form-action 'self'; base-uri 'self'; frame-ancestors 'self'; object-src 'none'");

    $page = $_GET['page'] ?? 'week';
    if (!is_string($page)) {
        $page = 'week';
    }
    $actionError = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            handle_post();
        } catch (PDOException $exception) {
            error_log('Evermeals action failed: ' . $exception->getMessage());
            $actionError = 'Die Änderung konnte nicht gespeichert werden. Bitte prüfe die Eingaben oder versuche es später erneut.';
        } catch (RuntimeException $exception) {
            $actionError = $exception->getMessage();
        } catch (Throwable $exception) {
            error_log('Evermeals action failed: ' . get_class($exception) . ': ' . $exception->getMessage());
            $actionError = 'Die Änderung konnte nicht verarbeitet werden. Bitte versuche es später erneut.';
        }
    }

    if ($page === 'image') {
        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            http_response_code(404);
            exit;
        }
        serve_recipe_image($id);
    }

    $error = $actionError;
    try {
        $data = page_data($page);
    } catch (PDOException $exception) {
        error_log('Evermeals request failed: ' . $exception->getMessage());
        $error ??= 'Die Anfrage konnte nicht verarbeitet werden. Bitte versuche es später erneut.';
        $page = 'week';
        $data = ['days' => [], 'people' => [], 'all_recipes' => [], 'dessert_enabled' => false, 'week_start' => date('Y-m-d')];
    } catch (RuntimeException $exception) {
        if (str_contains($exception->getMessage(), 'Datenbank')) {
            $error ??= $exception->getMessage();
            $page = 'week';
            $data = ['days' => [], 'people' => [], 'all_recipes' => [], 'dessert_enabled' => false, 'week_start' => date('Y-m-d')];
        } else {
            http_response_code($exception->getMessage() === 'Die angeforderte Seite wurde nicht gefunden.' ? 404 : 400);
            $error ??= $exception->getMessage();
            $page = 'week';
            try {
                $data = page_data('week');
            } catch (Throwable $nestedException) {
                $data = ['days' => [], 'people' => [], 'all_recipes' => [], 'dessert_enabled' => false, 'week_start' => date('Y-m-d')];
            }
        }
    }
    render_page($page, $data, $error);
} catch (Throwable $exception) {
    error_log('Evermeals fatal request error: ' . get_class($exception) . ': ' . $exception->getMessage());
    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width">';
    echo '<link rel="icon" type="image/svg+xml" href="assets/evermeals-mark.svg">';
    echo '<link rel="icon" href="favicon.ico" type="image/x-icon">';
    echo '<title>Evermeals</title><body><main><h1>Evermeals</h1>';
    echo '<p>Die Anwendung ist derzeit nicht verfügbar. Bitte prüfe die Serverkonfiguration oder versuche es später erneut.</p>';
    echo '</main><footer><p>Made with AI by '
        . '<a href="https://github.com/zimmardev" rel="noopener noreferrer">zimmardev</a>'
        . '</p></footer></body></html>';
}
