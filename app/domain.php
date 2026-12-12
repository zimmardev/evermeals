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

function format_display_date(?string $date): ?string
{
    if ($date === null || $date === '') {
        return null;
    }

    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
        throw new UnexpectedValueException('Stored date is not a valid ISO date.');
    }

    return $parsed->format('d.m.Y');
}

/**
 * Ranks every candidate by preference score first and cooking history second.
 * Likes are worth 2 points, neutral or missing ratings 1, and dislikes 0.
 */
function rank_recipes_by_preferences(
    array $recipes,
    array $presentPersonIds,
    ?string $asOfDate = null
): array
{
    if ($presentPersonIds === []) {
        return [];
    }

    $presentPersonIds = array_values(array_unique(array_map('strval', $presentPersonIds)));
    $candidates = [];
    foreach ($recipes as $recipe) {
        $preferences = $recipe['preferences'] ?? [];
        $likes = 0;
        $neutrals = 0;
        $dislikes = 0;
        foreach ($presentPersonIds as $personId) {
            $rating = $preferences[$personId] ?? 'neutral';
            if ($rating === 'like') {
                $likes++;
            } elseif ($rating === 'dislike') {
                $dislikes++;
            } else {
                $neutrals++;
            }
        }

        $lastCooked = ($recipe['last_cooked'] ?? null) ?: null;
        if (isset($recipe['cooked_dates']) && is_array($recipe['cooked_dates'])) {
            $lastCooked = null;
            foreach ($recipe['cooked_dates'] as $cookedDate) {
                if ($asOfDate === null || $cookedDate <= $asOfDate) {
                    $lastCooked = $cookedDate;
                    break;
                }
            }
            unset($recipe['cooked_dates']);
        } elseif ($asOfDate !== null && $lastCooked !== null && $lastCooked > $asOfDate) {
            $lastCooked = null;
        }
        $recipe['like_count'] = $likes;
        $recipe['neutral_count'] = $neutrals;
        $recipe['dislike_count'] = $dislikes;
        $recipe['preference_score'] = $likes * 2 + $neutrals;
        $recipe['last_cooked'] = $lastCooked;
        $candidates[] = $recipe;
    }

    usort($candidates, static function (array $a, array $b): int {
        $scoreOrder = $b['preference_score'] <=> $a['preference_score'];
        if ($scoreOrder !== 0) {
            return $scoreOrder;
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

    foreach ($candidates as &$recipe) {
        $preferenceParts = [];
        if ($recipe['like_count'] > 0) {
            $preferenceParts[] = $recipe['like_count'] === 1
                ? '1 mag es'
                : $recipe['like_count'] . ' mögen es';
        }
        if ($recipe['neutral_count'] > 0) {
            $preferenceParts[] = $recipe['neutral_count'] . ' neutral';
        }
        if ($recipe['dislike_count'] > 0) {
            $preferenceParts[] = $recipe['dislike_count'] === 1
                ? '1 mag es nicht'
                : $recipe['dislike_count'] . ' mögen es nicht';
        }
        $preferenceReason = match (count($preferenceParts)) {
            1 => match (true) {
                $recipe['dislike_count'] > 0 => 'Alle mögen es nicht.',
                $recipe['neutral_count'] > 0 => 'Alle sind neutral.',
                default => 'Alle mögen es.',
            },
            default => implode(', ', $preferenceParts) . '.',
        };
        $historyReason = $recipe['last_cooked'] === null
            ? 'Noch nie gekocht.'
            : 'Zuletzt gekocht am ' . format_display_date($recipe['last_cooked']) . '.';
        $recipe['reason'] = $preferenceReason . ' ' . $historyReason;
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
