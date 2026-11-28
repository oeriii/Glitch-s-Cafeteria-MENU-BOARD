<?php
declare(strict_types=1);

/** Shared filter builder for manager order table + CSV export. */
function order_filters(array $g): array
{
    $where = ['1=1'];
    $p = [];
    $status = $g['status'] ?? 'all';
    $map = ['active' => ['NEW', 'READY'], 'NEW' => ['NEW'], 'READY' => ['READY'], 'CLAIMED' => ['CLAIMED'],
            'CANCELLED' => ['CANCELLED'], 'EXPIRED' => ['EXPIRED']];
    if (isset($map[$status])) {
        $where[] = 'o.status IN (' . implode(',', array_fill(0, count($map[$status]), '?')) . ')';
        array_push($p, ...$map[$status]);
    }
    $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $g['from'] ?? '') ? $g['from'] : null;
    $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $g['to'] ?? '') ? $g['to'] : null;
    if ($from) { $where[] = 'o.order_date >= ?'; $p[] = $from; }
    if ($to) { $where[] = 'o.order_date <= ?'; $p[] = $to; }
    $qs = trim((string) ($g['q'] ?? ''));
    if ($qs !== '') {
        $where[] = '(o.order_code LIKE ? OR o.customer_name LIKE ? OR o.student_number LIKE ?)';
        array_push($p, "%$qs%", "%$qs%", "%$qs%");
    }
    return [implode(' AND ', $where), $p, compact('status', 'from', 'to', 'qs')];
}
