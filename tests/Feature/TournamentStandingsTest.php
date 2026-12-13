<?php

namespace Tests\Feature;

use App\Models\Tournament;
use App\Models\User;
use App\Support\TournamentStandings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TournamentStandingsTest extends TestCase
{
    use RefreshDatabase;

    private function makeEntry(Tournament $tournament): \App\Models\TournamentEntry
    {
        $user = User::factory()->create();
        $deck = $user->decks()->create(['name' => 'Torneo', 'visibility' => 'private', 'is_tournament_deck' => true]);

        return $tournament->entries()->create(['user_id' => $user->id, 'deck_id' => $deck->id]);
    }

    public function test_computes_wins_matches_played_and_opponent_win_percentage(): void
    {
        $tournament = Tournament::create([
            'name' => 'Copa X', 'status' => 'swiss', 'swiss_rounds' => 2, 'cut_size' => 2,
            'current_round' => 2, 'created_by_user_id' => User::factory()->create()->id,
        ]);

        $a = $this->makeEntry($tournament);
        $b = $this->makeEntry($tournament);
        $c = $this->makeEntry($tournament);
        $d = $this->makeEntry($tournament);

        // Round 1: a beats b, c beats d.
        $round1 = $tournament->rounds()->create(['number' => 1, 'phase' => 'swiss']);
        $round1->matches()->create(['entry_one_id' => $a->id, 'entry_two_id' => $b->id, 'winner_entry_id' => $a->id]);
        $round1->matches()->create(['entry_one_id' => $c->id, 'entry_two_id' => $d->id, 'winner_entry_id' => $c->id]);

        // Round 2: a beats c (a is now 2-0), b gets a bye (counts as a win but not a "match").
        $round2 = $tournament->rounds()->create(['number' => 2, 'phase' => 'swiss']);
        $round2->matches()->create(['entry_one_id' => $a->id, 'entry_two_id' => $c->id, 'winner_entry_id' => $a->id]);
        $round2->matches()->create(['entry_one_id' => $b->id, 'entry_two_id' => null, 'winner_entry_id' => $b->id, 'is_bye' => true]);
        $round2->matches()->create(['entry_one_id' => $d->id, 'entry_two_id' => null, 'winner_entry_id' => null]);
        // d's match in round 2 is unreported on purpose: it must not count toward standings.

        $standings = TournamentStandings::forTournament($tournament);
        $byId = collect($standings)->keyBy('entry_id');

        $this->assertSame(2, $byId[$a->id]['wins']);
        $this->assertSame(2, $byId[$a->id]['matches_played']);

        $this->assertSame(1, $byId[$b->id]['wins']);
        $this->assertTrue($byId[$b->id]['had_bye']);
        $this->assertSame(1, $byId[$b->id]['matches_played']); // only the round-1 match counts

        // a's opponents were b (0 real wins / 1 match = 0.0) and c (1 real win / 2 matches = 0.5).
        $this->assertEqualsWithDelta(0.25, $byId[$a->id]['opponent_win_percentage'], 0.001);

        // Standings ordered by wins desc: a (2) before b and c (1 each) before d (0).
        $this->assertSame($a->id, $standings[0]['entry_id']);
    }

    public function test_entry_id_is_the_final_ascending_tiebreak_when_wins_and_opponent_win_percentage_tie(): void
    {
        $tournament = Tournament::create([
            'name' => 'Copa Y', 'status' => 'swiss', 'swiss_rounds' => 1, 'cut_size' => 2,
            'current_round' => 1, 'created_by_user_id' => User::factory()->create()->id,
        ]);

        $a = $this->makeEntry($tournament);
        $b = $this->makeEntry($tournament);
        $c = $this->makeEntry($tournament);
        $d = $this->makeEntry($tournament);

        // Two independent 1-0 results, no shared opponents: a/b both end up 1-0 with
        // opponent_win_percentage 0.0 (their opponents lost their only match, 0/1 wins).
        $round = $tournament->rounds()->create(['number' => 1, 'phase' => 'swiss']);
        $round->matches()->create(['entry_one_id' => $a->id, 'entry_two_id' => $c->id, 'winner_entry_id' => $a->id]);
        $round->matches()->create(['entry_one_id' => $b->id, 'entry_two_id' => $d->id, 'winner_entry_id' => $b->id]);

        $standings = TournamentStandings::forTournament($tournament);
        $byId = collect($standings)->keyBy('entry_id');

        $this->assertEqualsWithDelta($byId[$a->id]['opponent_win_percentage'], $byId[$b->id]['opponent_win_percentage'], 0.001);
        $this->assertSame($byId[$a->id]['wins'], $byId[$b->id]['wins']);

        // a and b are fully tied (same wins, same opponent_win_percentage) — the lower
        // entry_id must sort first.
        $topTwoIds = collect($standings)->take(2)->pluck('entry_id')->all();
        $this->assertSame([min($a->id, $b->id), max($a->id, $b->id)], $topTwoIds);
    }

    private function tournament(int $cutSize = 2): Tournament
    {
        return Tournament::create([
            'name' => 'Copa Z', 'status' => 'swiss', 'swiss_rounds' => 3, 'cut_size' => $cutSize,
            'current_round' => 3, 'created_by_user_id' => User::factory()->create()->id,
        ]);
    }

    /** @param  array<int, array{0:\App\Models\TournamentEntry, 1:\App\Models\TournamentEntry}>  $results  winner first */
    private function playRound(Tournament $tournament, int $number, string $phase, array $results): void
    {
        $round = $tournament->rounds()->create(['number' => $number, 'phase' => $phase]);
        foreach ($results as [$winner, $loser]) {
            $round->matches()->create(['entry_one_id' => $winner->id, 'entry_two_id' => $loser->id, 'winner_entry_id' => $winner->id]);
        }
    }

    public function test_head_to_head_breaks_an_exact_tie_before_registration_order(): void
    {
        $tournament = $this->tournament();
        [$first, $second, $third, $fourth] = [$this->makeEntry($tournament), $this->makeEntry($tournament), $this->makeEntry($tournament), $this->makeEntry($tournament)];

        $this->playRound($tournament, 1, 'swiss', [[$third, $second], [$first, $fourth]]);
        $this->playRound($tournament, 2, 'swiss', [[$second, $first], [$fourth, $third]]);
        $this->playRound($tournament, 3, 'swiss', [[$second, $fourth], [$first, $third]]);

        $standings = TournamentStandings::forTournament($tournament);
        $byId = collect($standings)->keyBy('entry_id');

        // Both 2-1 with the same opponents' win percentage (4/9); second beat first in round 2.
        $this->assertSame(2, $byId[$first->id]['wins']);
        $this->assertSame(2, $byId[$second->id]['wins']);
        $this->assertEqualsWithDelta($byId[$first->id]['opponent_win_percentage'], $byId[$second->id]['opponent_win_percentage'], 1e-9);
        $this->assertSame([$second->id, $first->id], collect($standings)->take(2)->pluck('entry_id')->all());
    }

    public function test_opponents_win_percentage_still_comes_before_head_to_head(): void
    {
        $tournament = $this->tournament();
        $e = array_map(fn () => $this->makeEntry($tournament), range(0, 5));

        $this->playRound($tournament, 1, 'swiss', [[$e[0], $e[1]], [$e[2], $e[3]], [$e[5], $e[4]]]);
        $this->playRound($tournament, 2, 'swiss', [[$e[0], $e[1]], [$e[2], $e[4]], [$e[3], $e[5]]]);
        $this->playRound($tournament, 3, 'swiss', [[$e[2], $e[0]], [$e[1], $e[3]], [$e[5], $e[4]]]);

        $standings = collect(TournamentStandings::forTournament($tournament));
        $byId = $standings->keyBy('entry_id');
        $order = $standings->pluck('entry_id');

        // e1 and e3 both won once and e1 beat e3, but e3 faced tougher opponents (6/9 against 5/9).
        $this->assertSame(1, $byId[$e[1]->id]['wins']);
        $this->assertSame(1, $byId[$e[3]->id]['wins']);
        $this->assertGreaterThan($byId[$e[1]->id]['opponent_win_percentage'], $byId[$e[3]->id]['opponent_win_percentage']);
        $this->assertLessThan($order->search($e[1]->id), $order->search($e[3]->id));
    }

    public function test_final_standings_follow_how_far_each_entry_got_in_the_elimination(): void
    {
        $tournament = $this->tournament(cutSize: 4);
        [$a, $b, $c, $d, $e, $f] = array_map(fn () => $this->makeEntry($tournament), range(1, 6));

        $this->playRound($tournament, 1, 'swiss', [[$a, $b], [$c, $d], [$e, $f]]);
        $this->playRound($tournament, 2, 'elimination', [[$a, $d], [$b, $c]]);
        $this->playRound($tournament, 3, 'elimination', [[$b, $a]]);

        $standings = TournamentStandings::forTournament($tournament);

        // d lost its only swiss match and its semifinal, yet ranks above e, who won a swiss match
        // but did not make the cut.
        $this->assertSame([$b->id, $a->id, $c->id, $d->id, $e->id, $f->id], array_column($standings, 'entry_id'));
        $this->assertSame(['Campeón', 'Finalista', 'Semifinal', 'Semifinal', null, null], array_column($standings, 'stage'));
    }

    public function test_quarterfinal_losers_are_labelled_and_the_stage_is_empty_during_the_swiss(): void
    {
        $tournament = $this->tournament(cutSize: 8);
        $entries = array_map(fn () => $this->makeEntry($tournament), range(1, 8));

        $this->playRound($tournament, 1, 'swiss', [[$entries[0], $entries[1]], [$entries[2], $entries[3]], [$entries[4], $entries[5]], [$entries[6], $entries[7]]]);
        $this->assertSame([null], array_values(array_unique(array_column(TournamentStandings::forTournament($tournament), 'stage'))));

        $this->playRound($tournament, 2, 'elimination', [[$entries[0], $entries[7]], [$entries[2], $entries[5]], [$entries[4], $entries[3]], [$entries[6], $entries[1]]]);
        $stages = collect(TournamentStandings::forTournament($tournament))->pluck('stage', 'entry_id');

        $this->assertSame('Cuartos', $stages[$entries[7]->id]);
        $this->assertNull($stages[$entries[0]->id]); // still alive
    }
}
