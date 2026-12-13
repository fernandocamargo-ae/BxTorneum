<?php

namespace Tests\Feature;

use App\Models\Tournament;
use App\Models\TournamentEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TournamentPaymentProofTest extends TestCase
{
    use RefreshDatabase;

    private function tournament(string $type = 'official', string $status = 'registration'): Tournament
    {
        return Tournament::create([
            'name' => 'Copa X', 'type' => $type, 'status' => $status, 'swiss_rounds' => 3, 'cut_size' => 4,
            'current_round' => 0, 'created_by_user_id' => User::factory()->create(['is_admin' => true])->id,
        ]);
    }

    private function player(string $nickname = 'Pipo'): User
    {
        $user = User::factory()->create(['nickname' => $nickname]);
        $deck = $user->decks()->create(['name' => 'Mi torneo', 'visibility' => 'private', 'is_tournament_deck' => true]);
        $deck->deckBeyblades()->create(['line' => 'bx', 'position' => 1]);

        return $user;
    }

    private function photo(): UploadedFile
    {
        return UploadedFile::fake()->image('pago.jpg', 900, 1600);
    }

    private function joinWithPhoto(Tournament $tournament, User $player): TournamentEntry
    {
        $this->actingAs($player)->post("/tournament/{$tournament->id}/join", ['payment_proof' => $this->photo()])->assertRedirect();

        return TournamentEntry::where('user_id', $player->id)->firstOrFail();
    }

    public function test_an_official_tournament_asks_for_the_payment_proof(): void
    {
        $tournament = $this->tournament();

        $this->actingAs($this->player())->post("/tournament/{$tournament->id}/join")
            ->assertSessionHasErrors(['payment_proof' => 'Sube la foto de tu comprobante de pago.']);

        $this->assertDatabaseCount('tournament_entries', 0);
    }

    public function test_joining_with_the_photo_keeps_it_out_of_the_public_folder(): void
    {
        $entry = $this->joinWithPhoto($this->tournament(), $this->player());

        $this->assertNotNull($entry->payment_proof_path);
        Storage::disk('local')->assertExists($entry->payment_proof_path);
        Storage::disk('public')->assertMissing($entry->payment_proof_path);
    }

    public function test_only_pictures_up_to_2_mb_are_accepted(): void
    {
        $tournament = $this->tournament();
        $player = $this->player();

        foreach ([UploadedFile::fake()->create('pago.pdf', 100, 'application/pdf'), UploadedFile::fake()->image('pago.jpg')->size(2100)] as $bad) {
            $this->actingAs($player)->post("/tournament/{$tournament->id}/join", ['payment_proof' => $bad])->assertSessionHasErrors('payment_proof');
        }

        $this->assertDatabaseCount('tournament_entries', 0);
    }

    public function test_a_clandestine_tournament_does_not_require_it(): void
    {
        $tournament = $this->tournament('clandestine');

        $this->actingAs($this->player())->post("/tournament/{$tournament->id}/join")->assertRedirect()->assertSessionHasNoErrors();

        $this->assertNull(TournamentEntry::firstOrFail()->payment_proof_path);
    }

    public function test_the_player_and_the_admins_can_open_it_and_nobody_else(): void
    {
        $tournament = $this->tournament();
        $player = $this->player();
        $entry = $this->joinWithPhoto($tournament, $player);
        $url = "/tournament/{$tournament->id}/entries/{$entry->id}/payment-proof";

        $this->actingAs($player)->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->actingAs(User::factory()->create(['is_admin' => true]))->get($url)->assertOk();
        $this->actingAs($this->player('Otro'))->get($url)->assertForbidden();
        auth()->logout();
        $this->get($url)->assertRedirect('/login');
    }

    public function test_the_list_tells_everyone_who_sent_it_but_only_links_it_for_those_who_may_see_it(): void
    {
        $tournament = $this->tournament();
        $player = $this->player();
        $this->joinWithPhoto($tournament, $player);
        $url = "/tournament/{$tournament->id}/entries/".TournamentEntry::firstOrFail()->id.'/payment-proof';

        $this->actingAs($this->player('Otro'))->get('/tournament')->assertInertia(fn ($page) => $page
            ->where('entries.0.has_payment_proof', true)
            ->where('entries.0.payment_proof_url', null));

        $this->actingAs($player)->get('/tournament')->assertInertia(fn ($page) => $page->where('entries.0.payment_proof_url', $url));
        $this->actingAs(User::factory()->create(['is_admin' => true]))->get('/tournament')->assertInertia(fn ($page) => $page->where('entries.0.payment_proof_url', $url));
    }

    public function test_after_registration_closes_the_standings_keep_the_link_for_admins(): void
    {
        $tournament = $this->tournament();
        $this->joinWithPhoto($tournament, $this->player());
        $entry = TournamentEntry::firstOrFail();
        $tournament->update(['status' => 'swiss', 'current_round' => 1]);
        $url = "/tournament/{$tournament->id}/entries/{$entry->id}/payment-proof";

        $this->actingAs(User::factory()->create(['is_admin' => true]))->get('/tournament')
            ->assertInertia(fn ($page) => $page->where('standings.0.payment_proof_url', $url)->where('standings.0.has_payment_proof', true));
        $this->actingAs($this->player('Otro'))->get('/tournament')
            ->assertInertia(fn ($page) => $page->where('standings.0.payment_proof_url', null));
    }

    public function test_the_player_can_replace_it_while_registration_is_open(): void
    {
        $tournament = $this->tournament();
        $player = $this->player();
        $old = $this->joinWithPhoto($tournament, $player)->payment_proof_path;

        $this->actingAs($player)->post("/tournament/{$tournament->id}/payment-proof", ['payment_proof' => $this->photo()])
            ->assertRedirect()->assertSessionHas('success', 'Comprobante actualizado.');

        $new = TournamentEntry::firstOrFail()->payment_proof_path;
        $this->assertNotSame($old, $new);
        Storage::disk('local')->assertMissing($old);
        Storage::disk('local')->assertExists($new);

        $tournament->update(['status' => 'swiss']);
        $this->actingAs($player)->post("/tournament/{$tournament->id}/payment-proof", ['payment_proof' => $this->photo()])->assertStatus(422);
        $this->actingAs($this->player('Otro'))->post("/tournament/{$tournament->id}/payment-proof", ['payment_proof' => $this->photo()])->assertStatus(422);
    }

    public function test_the_photo_is_deleted_when_the_player_leaves_or_is_removed(): void
    {
        $tournament = $this->tournament();
        $leaving = $this->player();
        $removed = $this->player('Otro');
        $leavingPath = $this->joinWithPhoto($tournament, $leaving)->payment_proof_path;
        $removedEntry = $this->joinWithPhoto($tournament, $removed);
        $this->assertNotNull($leavingPath);
        $this->assertNotNull($removedEntry->payment_proof_path);

        $this->actingAs($leaving)->delete("/tournament/{$tournament->id}/leave")->assertRedirect();
        $this->actingAs(User::factory()->create(['is_admin' => true]))->delete("/tournament/{$tournament->id}/entries/{$removedEntry->id}")->assertRedirect();

        Storage::disk('local')->assertMissing($leavingPath);
        Storage::disk('local')->assertMissing($removedEntry->payment_proof_path);
    }
}
