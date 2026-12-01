<?php
declare(strict_types=1);

function normalize_ingredient_quantity(string $raw): ?string
{
    $raw = trim($raw);
    if ($raw === '') {
        return null;
    }
    if (!preg_match('/\A(?:[0-9]+(?:[,.][0-9]{1,3})?|[,.][0-9]{1,3})\z/', $raw)) {
        throw new RuntimeException('Eine Zutatenmenge ist ungültig. Nutze ein Komma und höchstens drei Nachkommastellen.');
    }

    $normalized = str_replace(',', '.', $raw);
    if ($normalized[0] === '.') {
        $normalized = '0' . $normalized;
    }
    $quantity = (float) $normalized;
    if ($quantity > 9999999) {
        throw new RuntimeException('Eine Zutatenmenge darf höchstens 9.999.999 betragen.');
    }

    return number_format($quantity, 3, '.', '');
}

function format_ingredient_quantity(mixed $quantity): string
{
    if ($quantity === null || $quantity === '') {
        return '';
    }
    if (!is_numeric($quantity)) {
        throw new UnexpectedValueException('Stored ingredient quantity is not numeric.');
    }

    $formatted = number_format((float) $quantity, 3, '.', '');
    $formatted = rtrim(rtrim($formatted, '0'), '.');
    return str_replace('.', ',', $formatted);
}

/**
 * Ranks candidate recipes without consulting persistence, so the exact policy
 * can be exercised by the CLI tests as well as by the weekly planner.
 *
 * Each recipe has id, title, preferences (person ID => like/neutral/dislike),
 * and last_cooked (YYYY-MM-DD or null).
 */
function rank_recipes(array $recipes, array $presentPersonIds): array
{
    if ($presentPersonIds === []) {
        return [];
    }

    $presentPersonIds = array_values(array_unique(array_map('strval', $presentPersonIds)));
    $ranked = [];

    foreach ($recipes as $recipe) {
        $preferences = $recipe['preferences'] ?? [];
        $disliked = false;
        $likes = 0;
        foreach ($presentPersonIds as $personId) {
            $rating = $preferences[$personId] ?? 'neutral';
            if ($rating === 'dislike') {
                $disliked = true;
                break;
            }
            if ($rating === 'like') {
                $likes++;
            }
        }
        if ($disliked) {
            continue;
        }

        $recipe['positive_count'] = $likes;
        $recipe['last_cooked'] = $recipe['last_cooked'] ?: null;
        $ranked[] = $recipe;
    }

    usort($ranked, static function (array $a, array $b): int {
        $likeOrder = $b['positive_count'] <=> $a['positive_count'];
        if ($likeOrder !== 0) {
            return $likeOrder;
        }

        $aNeverCooked = $a['last_cooked'] === null;
        $bNeverCooked = $b['last_cooked'] === null;
        if ($aNeverCooked !== $bNeverCooked) {
            return $aNeverCooked ? -1 : 1;
        }
        if (!$aNeverCooked) {
            $dateOrder = strcmp((string) $a['last_cooked'], (string) $b['last_cooked']);
            if ($dateOrder !== 0) {
                return $dateOrder;
            }
        }

        $titleOrder = strcasecmp((string) $a['title'], (string) $b['title']);
        return $titleOrder !== 0 ? $titleOrder : ((int) $a['id'] <=> (int) $b['id']);
    });

    $personCount = count($presentPersonIds);
    foreach ($ranked as &$recipe) {
        if ($recipe['positive_count'] === $personCount) {
            $recipe['reason'] = 'Alle Anwesenden mögen es.';
        } elseif ($recipe['positive_count'] > 0) {
            $recipe['reason'] = sprintf(
                '%d von %d Anwesenden mögen es.',
                $recipe['positive_count'],
                $personCount
            );
        } elseif ($recipe['last_cooked'] === null) {
            $recipe['reason'] = 'Noch nie gekocht.';
        } else {
            $recipe['reason'] = 'Zuletzt gekocht am ' . $recipe['last_cooked'] . '.';
        }
    }
    unset($recipe);

    return $ranked;
}

function rank_unanimously_liked_recipes(array $recipes, array $presentPersonIds): array
{
    if ($presentPersonIds === []) {
        return [];
    }

    $presentPersonIds = array_values(array_unique(array_map('strval', $presentPersonIds)));
    $candidates = [];
    foreach ($recipes as $recipe) {
        $preferences = $recipe['preferences'] ?? [];
        $everyoneLikes = true;
        foreach ($presentPersonIds as $personId) {
            if (($preferences[$personId] ?? 'neutral') !== 'like') {
                $everyoneLikes = false;
                break;
            }
        }
        if ($everyoneLikes) {
            $recipe['last_cooked'] = $recipe['last_cooked'] ?: null;
            $candidates[] = $recipe;
        }
    }

    usort($candidates, static function (array $a, array $b): int {
        $aNeverCooked = $a['last_cooked'] === null;
        $bNeverCooked = $b['last_cooked'] === null;
        if ($aNeverCooked !== $bNeverCooked) {
            return $aNeverCooked ? -1 : 1;
        }
        if (!$aNeverCooked) {
            $dateOrder = strcmp((string) $a['last_cooked'], (string) $b['last_cooked']);
            if ($dateOrder !== 0) {
                return $dateOrder;
            }
        }

        $titleOrder = strcasecmp((string) $a['title'], (string) $b['title']);
        return $titleOrder !== 0 ? $titleOrder : ((int) $a['id'] <=> (int) $b['id']);
    });

    foreach ($candidates as &$recipe) {
        $recipe['reason'] = $recipe['last_cooked'] === null
            ? 'Alle Anwesenden mögen es; noch nie gekocht.'
            : 'Alle Anwesenden mögen es; zuletzt gekocht am ' . $recipe['last_cooked'] . '.';
    }
    unset($recipe);

    return $candidates;
}

function resolve_attendance_status(
    ?string $dateStatus,
    ?string $weeklyStatus
): string {
    return $dateStatus ?? $weeklyStatus ?? 'undecided';
}

function valid_iso_date(string $date): bool
{
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $parsed !== false && $parsed->format('Y-m-d') === $date;
}

function week_dates(string $date): array
{
    $start = new DateTimeImmutable($date);
    $start = $start->modify('monday this week');
    $dates = [];
    for ($offset = 0; $offset < 7; $offset++) {
        $dates[] = $start->modify('+' . $offset . ' days');
    }
    return $dates;
}
