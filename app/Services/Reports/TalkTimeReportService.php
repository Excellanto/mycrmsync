<?php

namespace App\Services\Reports;

use App\Models\CallLog;
use App\Models\User;
use Carbon\Carbon;

final class TalkTimeReportService
{
    /**
     * @return array{
     *     summary: array{
     *         total_calls: int,
     *         total_talk_time_sec: int,
     *         avg_duration_sec: int,
     *         incoming_talk_time_sec: int,
     *         outgoing_talk_time_sec: int,
     *         missed_calls: int,
     *         incoming_calls: int,
     *         outgoing_calls: int
     *     },
     *     by_day: list<array{date: string, label: string, calls: int, talk_time_sec: int, incoming_sec: int, outgoing_sec: int}>,
     *     longest_calls: list<array{started_at: string|null, direction: string, phone: string, contact_name: string|null, duration_sec: int}>,
     *     directions: array{INCOMING: int, OUTGOING: int, MISSED: int, UNKNOWN: int}
     * }
     */
    public function build(User $subject, Carbon $start, Carbon $end): array
    {
        $logs = CallLog::query()
            ->where('user_id', (string) $subject->id)
            ->where(function ($q) use ($start, $end) {
                $q->whereBetween('started_at', [$start, $end])
                    ->orWhere(function ($inner) use ($start, $end) {
                        $inner->whereNull('started_at')
                            ->whereBetween('created_at', [$start, $end]);
                    });
            })
            ->orderByRaw('started_at desc nulls last')
            ->orderByDesc('created_at')
            ->get([
                'id',
                'direction',
                'phone_e164',
                'phone_raw',
                'contact_name',
                'duration_sec',
                'started_at',
                'created_at',
            ]);

        $totalTalk = 0;
        $incomingTalk = 0;
        $outgoingTalk = 0;
        $incomingCalls = 0;
        $outgoingCalls = 0;
        $missedCalls = 0;
        $directions = [
            'INCOMING' => 0,
            'OUTGOING' => 0,
            'MISSED' => 0,
            'UNKNOWN' => 0,
        ];

        /** @var array<string, array{date: string, label: string, calls: int, talk_time_sec: int, incoming_sec: int, outgoing_sec: int}> $byDayMap */
        $byDayMap = [];

        foreach ($logs as $log) {
            $direction = strtoupper(trim((string) ($log->direction ?? 'UNKNOWN')));
            if (! array_key_exists($direction, $directions)) {
                $direction = 'UNKNOWN';
            }
            $directions[$direction]++;

            $duration = max(0, (int) ($log->duration_sec ?? 0));
            $totalTalk += $duration;

            if ($direction === 'INCOMING') {
                $incomingCalls++;
                $incomingTalk += $duration;
            } elseif ($direction === 'OUTGOING') {
                $outgoingCalls++;
                $outgoingTalk += $duration;
            } elseif ($direction === 'MISSED') {
                $missedCalls++;
            }

            $at = $log->started_at ?? $log->created_at;
            if ($at instanceof Carbon) {
                $key = $at->toDateString();
                if (! isset($byDayMap[$key])) {
                    $byDayMap[$key] = [
                        'date' => $key,
                        'label' => $at->format('d M Y'),
                        'calls' => 0,
                        'talk_time_sec' => 0,
                        'incoming_sec' => 0,
                        'outgoing_sec' => 0,
                    ];
                }
                $byDayMap[$key]['calls']++;
                $byDayMap[$key]['talk_time_sec'] += $duration;
                if ($direction === 'INCOMING') {
                    $byDayMap[$key]['incoming_sec'] += $duration;
                } elseif ($direction === 'OUTGOING') {
                    $byDayMap[$key]['outgoing_sec'] += $duration;
                }
            }
        }

        $byDay = $this->fillDaySeries($start, $end, $byDayMap);
        $totalCalls = $logs->count();

        $longest = $logs
            ->filter(fn (CallLog $log) => (int) ($log->duration_sec ?? 0) > 0)
            ->sortByDesc(fn (CallLog $log) => (int) $log->duration_sec)
            ->take(15)
            ->values()
            ->map(fn (CallLog $log) => [
                'started_at' => ($log->started_at ?? $log->created_at)?->toIso8601String(),
                'direction' => (string) ($log->direction ?? 'UNKNOWN'),
                'phone' => (string) ($log->phone_e164 ?: $log->phone_raw ?: '—'),
                'contact_name' => $log->contact_name,
                'duration_sec' => (int) ($log->duration_sec ?? 0),
            ])
            ->all();

        return [
            'summary' => [
                'total_calls' => $totalCalls,
                'total_talk_time_sec' => $totalTalk,
                'avg_duration_sec' => $totalCalls > 0 ? (int) round($totalTalk / $totalCalls) : 0,
                'incoming_talk_time_sec' => $incomingTalk,
                'outgoing_talk_time_sec' => $outgoingTalk,
                'missed_calls' => $missedCalls,
                'incoming_calls' => $incomingCalls,
                'outgoing_calls' => $outgoingCalls,
            ],
            'by_day' => $byDay,
            'longest_calls' => $longest,
            'directions' => $directions,
        ];
    }

    /**
     * @param  array<string, array{date: string, label: string, calls: int, talk_time_sec: int, incoming_sec: int, outgoing_sec: int}>  $byDayMap
     * @return list<array{date: string, label: string, calls: int, talk_time_sec: int, incoming_sec: int, outgoing_sec: int}>
     */
    private function fillDaySeries(Carbon $start, Carbon $end, array $byDayMap): array
    {
        $result = [];
        $cursor = $start->copy()->startOfDay();
        $last = $end->copy()->startOfDay();

        while ($cursor->lte($last)) {
            $key = $cursor->toDateString();
            $result[] = $byDayMap[$key] ?? [
                'date' => $key,
                'label' => $cursor->format('d M Y'),
                'calls' => 0,
                'talk_time_sec' => 0,
                'incoming_sec' => 0,
                'outgoing_sec' => 0,
            ];
            $cursor->addDay();
        }

        return $result;
    }
}
