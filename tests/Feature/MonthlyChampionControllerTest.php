<?php

namespace Tests\Feature;

use App\Models\MonthlyChampion;
use App\Models\Part;
use App\Models\Tournament;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MonthlyChampionControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_index_is_public_and_needs_no_login(): void
    {
        MonthlyChampion::create(['month' => 'Agosto 2026', 'champion_nickname' => 'Ricardo', 'image_path' => null]);

        $this->get('/campeones-mensuales')->assertInertia(fn ($page) => $page
            ->component('MonthlyChampions/Index')
            ->has('groups', 1)
            ->where('groups.0.year', 2026)
            ->has('groups.0.champions', 1)
            ->where('groups.0.champions.0.month', 'Agosto 2026')
            ->where('groups.0.champions.0.month_name', 'Agosto')
            ->where('groups.0.champions.0.champion_nickname', 'Ricardo')
        );
    }

    public function test_months_are_grouped_by_year_desc_and_ordered_chronologically(): void
    {
        MonthlyChampion::create(['month' => 'Octubre 2026', 'champion_nickname' => 'ItsMrPanda']);
        MonthlyChampion::create(['month' => 'Enero 2026', 'champion_nickname' => 'Gustavo Santi']);
        MonthlyChampion::create(['month' => 'Enero 2027', 'champion_nickname' => 'Nuevo']);

        $this->get('/campeones-mensuales')->assertInertia(fn ($page) => $page
            ->has('groups', 2)
            // Most recent year first.
            ->where('groups.0.year', 2027)
            ->where('groups.1.year', 2026)
            // Within 2026, Enero comes before Octubre.
            ->where('groups.1.champions.0.month_name', 'Enero')
            ->where('groups.1.champions.1.month_name', 'Octubre')
        );
    }

    public function test_a_champion_linked_to_a_player_shows_their_account_and_the_title(): void
    {
        $haydee = User::factory()->create(['nickname' => 'Haydee', 'avatar_path' => 'avatars/haydee.jpg']);
        MonthlyChampion::create(['month' => 'Diciembre 2026', 'title' => 'Torneo de campeones', 'user_id' => $haydee->id, 'champion_nickname' => 'Haydée']);
        MonthlyChampion::create(['month' => 'Diciembre 2026', 'title' => 'Torneo mensual', 'user_id' => $haydee->id, 'champion_nickname' => 'Haydée']);

        $this->get('/campeones-mensuales')->assertInertia(fn ($page) => $page
            ->has('groups.0.champions', 2)
            ->where('groups.0.champions.0.title', 'Torneo de campeones')
            ->where('groups.0.champions.1.title', 'Torneo mensual')
            ->where('groups.0.champions.0.champion_nickname', 'Haydee')
            ->where('groups.0.champions.0.player_id', $haydee->id)
            ->where('groups.0.champions.0.avatar_url', $haydee->avatar_url)
        );
    }

    public function test_the_typed_name_is_kept_when_the_linked_account_is_deleted(): void
    {
        $haydee = User::factory()->create(['nickname' => 'Haydee']);
        MonthlyChampion::create(['month' => 'Diciembre 2026', 'user_id' => $haydee->id, 'champion_nickname' => 'Haydée']);
        $haydee->delete();

        $this->get('/campeones-mensuales')->assertInertia(fn ($page) => $page
            ->where('groups.0.champions.0.champion_nickname', 'Haydée')
            ->where('groups.0.champions.0.player_id', null)
            ->where('groups.0.champions.0.avatar_url', null)
            ->where('groups.0.champions.0.title', null)
        );
    }

    public function test_a_title_linked_to_its_tournament_shows_the_deck_the_champion_won_with(): void
    {
        $haydee = User::factory()->create(['nickname' => 'Haydee']);
        $deck = $haydee->decks()->create(['name' => '13-12-26 mensual', 'visibility' => 'private', 'is_tournament_deck' => true]);
        $combo = $deck->deckBeyblades()->create(['line' => 'ux', 'position' => 1]);
        foreach (['blade' => 'Silver Wolf', 'ratchet' => '9-60', 'bit' => 'Free Ball'] as $slot => $name) {
            $combo->parts()->attach(Part::firstOrCreate(['name' => $name], ['type' => $slot])->id, ['slot' => $slot]);
        }
        $tournament = Tournament::create([
            'name' => 'domingo 13/12/2026', 'type' => 'official', 'status' => 'completed', 'swiss_rounds' => 3,
            'cut_size' => 4, 'current_round' => 5, 'created_by_user_id' => $haydee->id,
        ]);
        $entry = $tournament->entries()->create(['user_id' => $haydee->id, 'deck_id' => $deck->id]);
        $tournament->update(['champion_entry_id' => $entry->id]);
        // She changes her tournament deck afterwards: the page keeps the one from that tournament.
        $deck->delete();

        MonthlyChampion::create(['month' => 'Diciembre 2026', 'title' => 'Torneo mensual', 'user_id' => $haydee->id, 'tournament_id' => $tournament->id]);
        MonthlyChampion::create(['month' => 'Noviembre 2026', 'champion_nickname' => 'Ricardo']);

        $this->get('/campeones-mensuales')->assertInertia(fn ($page) => $page
            ->where('groups.0.champions.0.deck', null)
            ->where('groups.0.champions.1.deck.tournament_name', 'domingo 13/12/2026')
            ->where('groups.0.champions.1.deck.name', '13-12-26 mensual')
            ->where('groups.0.champions.1.deck.combos', [
                ['line' => 'ux', 'parts' => ['blade' => 'Silver Wolf', 'ratchet' => '9-60', 'bit' => 'Free Ball']],
            ])
        );
    }

    public function test_the_month_can_carry_a_message_for_everyone(): void
    {
        MonthlyChampion::create(['month' => 'Diciembre 2026', 'champion_nickname' => 'Haydee', 'message' => "Felicitamos a la campeona.\nFelices fiestas."]);
        MonthlyChampion::create(['month' => 'Noviembre 2026', 'champion_nickname' => 'Ricardo']);

        $this->get('/campeones-mensuales')->assertInertia(fn ($page) => $page
            ->where('groups.0.champions.0.message', null)
            ->where('groups.0.champions.1.message', "Felicitamos a la campeona.\nFelices fiestas.")
        );
    }

    public function test_guests_cannot_add_a_monthly_champion(): void
    {
        $this->post('/campeones-mensuales', ['month' => 'Septiembre 2026'])
            ->assertRedirect('/login');
    }

    public function test_non_admin_cannot_add_a_monthly_champion(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => false]))
            ->post('/campeones-mensuales', ['month' => 'Septiembre 2026'])
            ->assertForbidden();
    }

    public function test_admin_can_add_a_monthly_champion_without_a_photo(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post('/campeones-mensuales', [
                'month' => 'Septiembre 2026',
                'champion_nickname' => 'Ricardo',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('monthly_champions', [
            'month' => 'Septiembre 2026',
            'champion_nickname' => 'Ricardo',
            'image_path' => null,
        ]);
    }

    public function test_month_is_required_to_add_a_monthly_champion(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post('/campeones-mensuales', ['champion_nickname' => 'Ricardo'])
            ->assertSessionHasErrors('month');
    }
}
