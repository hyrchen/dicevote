<?php
/** 后台表单和计分共用一份默认值；负数只用于划掉。 */
const DICEVOTE_SCORE_DEFAULTS = [
    'favorites' => DICEVOTE_FAVORITE_WEIGHTS,
    'draws' => DICEVOTE_DRAW_WEIGHTS,
    'guests' => DICEVOTE_GUEST_WEIGHTS,
    'guestCap' => DICEVOTE_GUEST_CAP,
    'veto' => DICEVOTE_VETO,
    'ratingScale' => DICEVOTE_RATING_SCALE,
    'ratingWeights' => DICEVOTE_RATING_WEIGHTS,
    'tgaWin' => DICEVOTE_TGA_WIN,
    'tgaNom' => DICEVOTE_TGA_NOM,
];

function dicevote_score_rules(PDO $pdo): array
{
    $value = $pdo->query('SELECT rules FROM scoring WHERE id = 1')->fetchColumn();
    return $value === false ? DICEVOTE_SCORE_DEFAULTS : json_decode($value, true, 512, JSON_THROW_ON_ERROR);
}

function dicevote_save_scores(PDO $pdo, array $input): void
{
    $rules = DICEVOTE_SCORE_DEFAULTS;
    foreach ($rules as $key => $default) {
        $value = $input[$key] ?? null;
        if (is_array($default) && (!is_array($value) || count($value) !== count($default))) {
            dicevote_fail('BAD_RULES', '请填写完整的计分规则。');
        }
        $weights = $key === 'ratingWeights';
        $min = $key === 'veto' ? -999 : 0;
        $max = $key === 'veto' ? 0 : ($weights ? 1 : 999);
        $precision = $weights ? 2 : 1;
        foreach (is_array($default) ? array_keys($default) : [null] as $index) {
            $number = $index === null ? $value : ($value[$index] ?? null);
            if ((!is_float($number) && !is_int($number)) || !is_finite($number)
                || $number < $min || $number > $max || round($number, $precision) != $number) {
                dicevote_fail('BAD_SCORE', '分值或权重超出允许范围，请检查输入。');
            }
            if ($index === null) {
                $rules[$key] = $number;
            } else {
                $rules[$key][$index] = $number;
            }
        }
    }
    $stmt = $pdo->prepare('INSERT INTO scoring (id, rules) VALUES (1, ?) ON DUPLICATE KEY UPDATE rules = VALUES(rules)');
    $stmt->execute([json_encode($rules, JSON_THROW_ON_ERROR)]);
}
