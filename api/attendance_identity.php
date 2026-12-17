<?php
/** 领取核心票时已绑定固定成员；场次显示名取本场昵称。 */
require_once __DIR__ . '/lib.php';

function dv_candidates(PDO $pdo, int $roundId): array
{
    $rows = dv_query($pdo, "SELECT p.id,p.name,p.free,p.member_id FROM players p
        JOIN members m ON m.id=p.member_id
        WHERE p.round_id=? AND p.kind='invite' AND m.enabled=1 AND m.role='core' ORDER BY p.seat", [$roundId]);
    $out = [];
    foreach ($rows as $row) {
        $out[] = [
            'name' => $row['name'], 'slots' => dicevote_decode_str_list($row['free']),
            'memberId' => (int)$row['member_id'], 'playerId' => (int)$row['id'],
        ];
    }
    return $out;
}
