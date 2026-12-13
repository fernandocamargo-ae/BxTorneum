<?php

namespace App\Support;

use App\Models\Tournament;

class TournamentStandings
{
    /**
     * Order: how far the entry got in the elimination, then wins, opponents' win percentage,
     * head-to-head among the entries still tied and, last, registration order.
     *
     * @return array<int, array{entry_id:int, wins:int, matches_played:int, opponent_win_percentage:float, had_bye:bool, stage:?string}>
     */
    public static function forTournament(Tournament $tournament): array
    {
        $entryIds = $tournament->entries()->pluck('id');
        $rounds = $tournament->rounds()->with('matches')->get();

        $stats = [];
        foreach ($entryIds as $entryId) {
            $stats[$entryId] = [
                'entry_id' => $entryId,
                'wins' => 0,
                'match_wins' => 0,
                'matches_played' => 0,
                'had_bye' => false,
                'opponents' => [],
                'beaten' => [],
                'elimination_played' => 0,
                'elimination_wins' => 0,
            ];
        }

        foreach ($rounds as $round) {
            foreach ($round->matches as $match) {
                if ($match->winner_entry_id === null) {
                    continue;
                }

                if ($match->is_bye) {
                    $stats[$match->entry_one_id]['wins']++;
                    $stats[$match->entry_one_id]['had_bye'] = true;
                    continue;
                }

                $loserId = $match->winner_entry_id === $match->entry_one_id ? $match->entry_two_id : $match->entry_one_id;

                foreach ([$match->entry_one_id, $match->entry_two_id] as $entryId) {
                    $stats[$entryId]['matches_played']++;
                    if ($round->phase === 'elimination') {
                        $stats[$entryId]['elimination_played']++;
                    }
                }
                $stats[$match->entry_one_id]['opponents'][] = $match->entry_two_id;
                $stats[$match->entry_two_id]['opponents'][] = $match->entry_one_id;

                $stats[$match->winner_entry_id]['wins']++;
                $stats[$match->winner_entry_id]['match_wins']++;
                $stats[$match->winner_entry_id]['beaten'][] = $loserId;
                if ($round->phase === 'elimination') {
                    $stats[$match->winner_entry_id]['elimination_wins']++;
                }
            }
        }

        foreach ($stats as &$row) {
            $percentages = array_map(function (int $opponentId) use ($stats) {
                $opponent = $stats[$opponentId];

                return $opponent['matches_played'] > 0
                    ? $opponent['match_wins'] / $opponent['matches_played']
                    : 0.0;
            }, $row['opponents']);

            $row['opponent_win_percentage'] = count($percentages) > 0
                ? array_sum($percentages) / count($percentages)
                : 0.0;
            $row['stage'] = self::stage($row, $tournament->cut_size);
        }
        unset($row);

        $rows = self::breakTiesHeadToHead(self::sortByRecord(array_values($stats)));

        return array_map(fn ($row) => array_diff_key($row, array_flip([
            'opponents', 'match_wins', 'beaten', 'elimination_played', 'elimination_wins',
        ])), $rows);
    }

    private static function sortByRecord(array $rows): array
    {
        usort($rows, fn ($a, $b) => self::recordKey($b) <=> self::recordKey($a) ?: $a['entry_id'] <=> $b['entry_id']);

        return $rows;
    }

    /** Everything that ranks an entry before head-to-head is looked at. */
    private static function recordKey(array $row): array
    {
        return [
            $row['elimination_played'],
            $row['elimination_wins'],
            $row['wins'],
            // Rounded so the same percentage added up in a different order still ties.
            round($row['opponent_win_percentage'], 9),
        ];
    }

    /**
     * Within each run of entries with the same record, the one that won more matches against
     * the others in that run goes first; registration order settles the rest.
     */
    private static function breakTiesHeadToHead(array $rows): array
    {
        $result = [];

        foreach (self::runsOfEqualRecord($rows) as $run) {
            if (count($run) > 1) {
                $ids = array_column($run, 'entry_id');
                usort($run, function ($a, $b) use ($ids) {
                    $winsInRun = fn ($row) => count(array_intersect($row['beaten'], $ids));

                    return $winsInRun($b) <=> $winsInRun($a) ?: $a['entry_id'] <=> $b['entry_id'];
                });
            }
            array_push($result, ...$run);
        }

        return $result;
    }

    private static function runsOfEqualRecord(array $rows): array
    {
        $runs = [];
        foreach ($rows as $row) {
            $last = array_key_last($runs);
            if ($last !== null && self::recordKey($runs[$last][0]) === self::recordKey($row)) {
                $runs[$last][] = $row;
            } else {
                $runs[] = [$row];
            }
        }

        return $runs;
    }

    /** The round an entry went out in, or Campeón; null while it is still playing or never made the cut. */
    private static function stage(array $row, int $cutSize): ?string
    {
        $played = $row['elimination_played'];
        if ($played === 0) {
            return null;
        }

        $finalReached = $cutSize >> ($played - 1) === 2;
        if ($row['elimination_wins'] === $played) {
            return $finalReached ? 'Campeón' : null;
        }

        return match ($cutSize >> ($played - 1)) {
            2 => 'Finalista',
            4 => 'Semifinal',
            8 => 'Cuartos',
            default => 'Octavos',
        };
    }
}
