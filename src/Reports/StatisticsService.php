<?php

namespace LoyaltySystem\Reports;

use WHMCS\Database\Capsule;

/**
 * Read-only aggregations powering the admin Reports page.
 *
 * Every method returns plain arrays / stdClass objects so the view
 * layer can render them with htmlspecialchars without surprises.
 * No writes — purely SELECT queries against indexed columns.
 *
 *   tierDistribution()      → counts of clients per tier (+ percentages)
 *   totalLiability()        → SUM(remaining_amount) across active buckets
 *   redemption30d()         → earned/consumed/expired/refunded over 30 days
 *   topClientsByBalance(N)  → top N clients by outstanding loyalty balance
 *   discountCodeStats()     → counts by status + total value issued/used
 *   tierHistoryStats(D)     → tier-change events in the last D days
 */
class StatisticsService
{
    /**
     * @return array<int, object> Each row: {tier_id, tier_name, tier_color, client_count, percentage}
     */
    public function tierDistribution()
    {
        // Phase 9.5: inner-join tblclients filtered to Active so ghost /
        // closed / deleted accounts cannot inflate the distribution. This
        // mirrors TierRepository::clientCount() for consistency with the
        // admin Tiers list.
        $rows = Capsule::table('mod_loyalty_client_tiers AS ct')
            ->join('tblclients AS c', 'c.id', '=', 'ct.client_id')
            ->leftJoin('mod_loyalty_tiers AS t', 't.id', '=', 'ct.tier_id')
            ->where('c.status', 'Active')
            ->select(
                't.id AS tier_id',
                't.name AS tier_name',
                't.color AS tier_color',
                't.sort_order',
                Capsule::raw('COUNT(*) AS client_count')
            )
            ->groupBy('t.id', 't.name', 't.color', 't.sort_order')
            ->orderBy('t.sort_order')
            ->get();

        $total = 0;
        foreach ($rows as $r) {
            $total += (int) $r->client_count;
        }

        $out = [];
        foreach ($rows as $r) {
            $count = (int) $r->client_count;
            $out[] = (object) [
                'tier_id'      => (int) $r->tier_id,
                'tier_name'    => (string) ($r->tier_name ?: 'Unassigned'),
                'tier_color'   => (string) ($r->tier_color ?: '#9ca3af'),
                'client_count' => $count,
                'percentage'   => $total > 0 ? round(($count / $total) * 100, 1) : 0.0,
            ];
        }
        return $out;
    }

    /**
     * @return object {total_amount, bucket_count, clients_with_balance, avg_per_client}
     */
    public function totalLiability()
    {
        $now = date('Y-m-d H:i:s');

        // Active clients only — Inactive/Closed accounts must not inflate
        // the outstanding-liability figure shown on the admin report.
        $agg = Capsule::table('mod_loyalty_transactions AS tx')
            ->join('tblclients AS c', 'c.id', '=', 'tx.client_id')
            ->where('c.status', 'Active')
            ->select(
                Capsule::raw('COALESCE(SUM(tx.remaining_amount), 0) AS total_amount'),
                Capsule::raw('COUNT(*) AS bucket_count'),
                Capsule::raw('COUNT(DISTINCT tx.client_id) AS clients_with_balance')
            )
            ->whereIn('tx.type', ['earn', 'manual_credit', 'refund'])
            ->where('tx.remaining_amount', '>', 0)
            ->where(function ($q) use ($now) {
                $q->whereNull('tx.expires_at')->orWhere('tx.expires_at', '>', $now);
            })
            ->first();

        $total = (float) ($agg->total_amount ?? 0);
        $clients = (int) ($agg->clients_with_balance ?? 0);
        $avg = $clients > 0 ? round($total / $clients, 2) : 0.0;

        return (object) [
            'total_amount'         => round($total, 2),
            'bucket_count'         => (int) ($agg->bucket_count ?? 0),
            'clients_with_balance' => $clients,
            'avg_per_client'       => $avg,
        ];
    }

    /**
     * Sums of each transaction type over the last $days days.
     *
     * @return object {earned, consumed, expired, refunded, net, days}
     */
    public function redemption30d($days = 30)
    {
        $since = date('Y-m-d 00:00:00', strtotime("-{$days} days"));

        // Active clients only — keep the redemption summary consistent with
        // the liability and tier-distribution reports.
        $rows = Capsule::table('mod_loyalty_transactions AS tx')
            ->join('tblclients AS c', 'c.id', '=', 'tx.client_id')
            ->where('c.status', 'Active')
            ->select(
                'tx.type AS type',
                Capsule::raw('SUM(ABS(tx.amount)) AS gross'),
                Capsule::raw('COUNT(*) AS cnt')
            )
            ->where('tx.created_at', '>=', $since)
            ->groupBy('tx.type')
            ->get();

        $totals = [
            'earn' => 0.0, 'manual_credit' => 0.0, 'refund' => 0.0,
            'consume' => 0.0, 'manual_debit' => 0.0, 'expire' => 0.0,
        ];
        $counts = [
            'earn' => 0, 'manual_credit' => 0, 'refund' => 0,
            'consume' => 0, 'manual_debit' => 0, 'expire' => 0,
        ];
        foreach ($rows as $r) {
            $type = (string) $r->type;
            if (isset($totals[$type])) {
                $totals[$type] = (float) $r->gross;
                $counts[$type] = (int) $r->cnt;
            }
        }

        $earned    = $totals['earn'] + $totals['manual_credit'] + $totals['refund'];
        $consumed  = $totals['consume'] + $totals['manual_debit'];
        $expired   = $totals['expire'];
        $refunded  = $totals['refund'];
        $net       = $earned - $consumed - $expired;

        return (object) [
            'days'      => (int) $days,
            'earned'    => round($earned, 2),
            'consumed'  => round($consumed, 2),
            'expired'   => round($expired, 2),
            'refunded'  => round($refunded, 2),
            'net'       => round($net, 2),
            'earn_count'     => $counts['earn'] + $counts['manual_credit'],
            'consume_count'  => $counts['consume'] + $counts['manual_debit'],
            'expire_count'   => $counts['expire'],
            'refund_count'   => $counts['refund'],
        ];
    }

    /**
     * @return array<int, object> {client_id, name, email, balance, tier_name, tier_color}
     */
    public function topClientsByBalance($limit = 10)
    {
        $now = date('Y-m-d H:i:s');

        $rows = Capsule::table('mod_loyalty_transactions AS tx')
            ->leftJoin('tblclients AS c', 'c.id', '=', 'tx.client_id')
            ->leftJoin('mod_loyalty_client_tiers AS ct', 'ct.client_id', '=', 'tx.client_id')
            ->leftJoin('mod_loyalty_tiers AS t', 't.id', '=', 'ct.tier_id')
            ->where('c.status', 'Active')
            ->select(
                'tx.client_id',
                'c.firstname',
                'c.lastname',
                'c.email',
                't.name AS tier_name',
                't.color AS tier_color',
                Capsule::raw('SUM(tx.remaining_amount) AS balance')
            )
            ->whereIn('tx.type', ['earn', 'manual_credit', 'refund'])
            ->where('tx.remaining_amount', '>', 0)
            ->where(function ($q) use ($now) {
                $q->whereNull('tx.expires_at')->orWhere('tx.expires_at', '>', $now);
            })
            ->groupBy('tx.client_id', 'c.firstname', 'c.lastname', 'c.email', 't.name', 't.color')
            ->orderByRaw('SUM(tx.remaining_amount) DESC')
            ->limit((int) $limit)
            ->get();

        $out = [];
        foreach ($rows as $r) {
            $name = trim((string) ($r->firstname ?? '') . ' ' . (string) ($r->lastname ?? ''));
            if ($name === '') {
                $name = (string) ($r->email ?: ('#' . (int) $r->client_id));
            }
            $out[] = (object) [
                'client_id'  => (int) $r->client_id,
                'name'       => $name,
                'email'      => (string) ($r->email ?? ''),
                'balance'    => round((float) $r->balance, 2),
                'tier_name'  => (string) ($r->tier_name ?? '—'),
                'tier_color' => (string) ($r->tier_color ?? '#9ca3af'),
            ];
        }
        return $out;
    }

    /**
     * @return object {total, active, used, expired, revoked,
     *                 total_value_issued, total_value_used}
     */
    public function discountCodeStats()
    {
        try {
            $byStatus = Capsule::table('mod_loyalty_discount_codes')
                ->select('status', Capsule::raw('COUNT(*) AS cnt'), Capsule::raw('COALESCE(SUM(amount),0) AS total'))
                ->groupBy('status')
                ->get();
        } catch (\Throwable $e) {
            $byStatus = [];
        }

        $counts = ['active' => 0, 'used' => 0, 'expired' => 0, 'revoked' => 0];
        $values = ['active' => 0.0, 'used' => 0.0, 'expired' => 0.0, 'revoked' => 0.0];
        foreach ($byStatus as $r) {
            $status = (string) $r->status;
            if (isset($counts[$status])) {
                $counts[$status] = (int) $r->cnt;
                $values[$status] = (float) $r->total;
            }
        }

        $totalCount = array_sum($counts);
        $totalIssued = array_sum($values);

        return (object) [
            'total'              => $totalCount,
            'active'             => $counts['active'],
            'used'               => $counts['used'],
            'expired'            => $counts['expired'],
            'revoked'            => $counts['revoked'],
            'total_value_issued' => round($totalIssued, 2),
            'total_value_used'   => round($values['used'], 2),
        ];
    }
}
