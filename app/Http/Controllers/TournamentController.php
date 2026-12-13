<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTournamentRequest;
use App\Models\Deck;
use App\Models\Tournament;
use App\Models\TournamentEntry;
use App\Support\TournamentPairing;
use App\Support\TournamentRoundFactory;
use App\Support\TournamentStandings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class TournamentController extends Controller
{
    public function store(StoreTournamentRequest $request): RedirectResponse
    {
        $this->authorize('createOfficial', Tournament::class);

        abort_if(
            Tournament::where('type', 'official')->where('format', 'individual')->where('status', '!=', 'completed')->exists(),
            422,
            'Ya hay un torneo oficial activo.'
        );

        $tournament = Tournament::create([
            'name' => $request->validated('name'),
            'type' => 'official',
            'status' => 'registration',
            'swiss_rounds' => $request->validated('swiss_rounds'),
            'cut_size' => $request->validated('cut_size'),
            'current_round' => 0,
            'created_by_user_id' => auth()->id(),
        ]);

        return redirect()->route('tournament.show')->with('success', "Torneo \"{$tournament->name}\" creado.");
    }

    public function storeClandestine(StoreTournamentRequest $request): RedirectResponse
    {
        $this->authorize('createClandestine', Tournament::class);

        $tournament = Tournament::create([
            'name' => $request->validated('name'),
            'type' => 'clandestine',
            'status' => 'registration',
            'swiss_rounds' => $request->validated('swiss_rounds'),
            'cut_size' => $request->validated('cut_size'),
            'current_round' => 0,
            'created_by_user_id' => auth()->id(),
        ]);

        return redirect()->route('tournament.view', $tournament)->with('success', "Torneo \"{$tournament->name}\" creado.");
    }

    public function update(StoreTournamentRequest $request, Tournament $tournament): RedirectResponse
    {
        $this->authorize('manage', $tournament);

        abort_unless($tournament->status === 'registration', 422, 'Solo puedes editar el torneo mientras las inscripciones están abiertas.');

        $tournament->update([
            'name' => $request->validated('name'),
            'swiss_rounds' => $request->validated('swiss_rounds'),
            'cut_size' => $request->validated('cut_size'),
        ]);

        return back()->with('success', "Torneo \"{$tournament->name}\" actualizado.");
    }

    public function removeEntry(Request $request, Tournament $tournament, TournamentEntry $entry): RedirectResponse
    {
        $this->authorize('manage', $tournament);

        abort_unless($tournament->status === 'registration', 422, 'Solo puedes quitar jugadores mientras las inscripciones están abiertas.');
        abort_unless($entry->tournament_id === $tournament->id, 404);

        $nickname = $entry->user?->nickname ?? $entry->team?->name ?? '?';
        $reason = trim((string) $request->input('reason', ''));
        $entry->deleteWithPaymentProof();

        $message = $reason !== ''
            ? "Se quitó a \"{$nickname}\" del torneo. Motivo: {$reason}"
            : "Se quitó a \"{$nickname}\" del torneo.";

        return back()->with('success', $message);
    }

    public function join(Request $request, Tournament $tournament): RedirectResponse
    {
        abort_if($tournament->isTeams(), 422, 'Este torneo es por equipos; se inscriben equipos desde su panel.');
        abort_unless($tournament->status === 'registration', 422, 'Las inscripciones ya cerraron.');

        abort_if(
            TournamentEntry::where('tournament_id', $tournament->id)->where('user_id', auth()->id())->exists(),
            422,
            'Ya estás inscrito.'
        );

        $deck = $this->eligibleTournamentDeck();
        abort_unless($deck, 422, 'Marca un deck de torneo con al menos un combo antes de unirte.');

        // No payment gateway: official tournaments are paid by transfer, so the receipt photo is the proof.
        $photo = $this->validatedPaymentProof($request, required: $tournament->isOfficial());

        $entry = TournamentEntry::create([
            'tournament_id' => $tournament->id,
            'user_id' => auth()->id(),
            'deck_id' => $deck->id,
        ]);
        if ($photo) {
            $entry->storePaymentProof($photo);
        }

        return back()->with('success', 'Te uniste al torneo.');
    }

    public function replacePaymentProof(Request $request, Tournament $tournament): RedirectResponse
    {
        abort_unless($tournament->status === 'registration', 422, 'Las inscripciones ya cerraron.');
        $entry = TournamentEntry::where('tournament_id', $tournament->id)->where('user_id', auth()->id())->first();
        abort_unless($entry, 422, 'No estás inscrito en este torneo.');

        $entry->storePaymentProof($this->validatedPaymentProof($request, required: true));

        return back()->with('success', 'Comprobante actualizado.');
    }

    public function paymentProof(Tournament $tournament, TournamentEntry $entry)
    {
        abort_unless($entry->tournament_id === $tournament->id && $entry->payment_proof_path, 404);
        abort_unless($entry->paymentProofVisibleTo(auth()->user()), 403);

        return Storage::disk('local')->response($entry->payment_proof_path, null, [
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function validatedPaymentProof(Request $request, bool $required): ?\Illuminate\Http\UploadedFile
    {
        $request->validate([
            'payment_proof' => [$required ? 'required' : 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'payment_proof.required' => 'Sube la foto de tu comprobante de pago.',
            'payment_proof.uploaded' => 'La foto pesa demasiado. Intenta con otra o con una captura de pantalla.',
            'payment_proof.image' => 'El comprobante debe ser una foto (JPG, PNG o WebP).',
            'payment_proof.mimes' => 'El comprobante debe ser una foto (JPG, PNG o WebP).',
            'payment_proof.max' => 'La foto pesa más de 2 MB. Intenta con otra o con una captura de pantalla.',
        ]);

        return $request->file('payment_proof');
    }

    public function leave(Tournament $tournament): RedirectResponse
    {
        abort_if($tournament->isTeams(), 422, 'Este torneo es por equipos.');
        abort_unless($tournament->status === 'registration', 422, 'Ya no puedes salir del torneo; las inscripciones cerraron.');

        $entry = TournamentEntry::where('tournament_id', $tournament->id)->where('user_id', auth()->id())->first();
        abort_unless($entry, 422, 'No estás inscrito en este torneo.');

        $entry->deleteWithPaymentProof();

        return back()->with('success', 'Saliste del torneo. Puedes volver a unirte cuando quieras.');
    }

    public function cut(Tournament $tournament): RedirectResponse
    {
        $this->authorize('manage', $tournament);

        abort_unless($tournament->status === 'swiss', 422, 'El torneo no está en fase suiza.');
        abort_unless($tournament->current_round === $tournament->swiss_rounds, 422, 'Aún faltan rondas suizas por jugar.');

        $currentRound = $tournament->rounds()->where('number', $tournament->current_round)->first();
        abort_if(
            $currentRound->matches()->whereNull('winner_entry_id')->exists(),
            422,
            'Faltan resultados de la última ronda suiza.'
        );

        $standings = TournamentStandings::forTournament($tournament);
        abort_if(count($standings) < $tournament->cut_size, 422, 'No hay suficientes jugadores inscritos para este corte.');

        $pairs = TournamentPairing::seedEliminationBracket($standings, $tournament->cut_size);
        TournamentRoundFactory::create($tournament, 'elimination', $pairs);

        return $this->redirectToTournament($tournament)->with('success', 'Corte a eliminatorias generado.');
    }

    /**
     * Keep the official tournament at /tournament (its tab), send clandestine ones to
     * their own page, so neither loses its navigation context after an action.
     */
    public function redirectToTournament(Tournament $tournament): RedirectResponse
    {
        if ($tournament->isTeams()) {
            return $tournament->isOfficial()
                ? redirect()->route('team-tournament.show')
                : redirect()->route('team-tournament.view', $tournament);
        }

        return $tournament->isOfficial()
            ? redirect()->route('tournament.show')
            : redirect()->route('tournament.view', $tournament);
    }

    public function show(?Tournament $tournament = null)
    {
        // A team tournament opened here has its own page.
        if ($tournament?->isTeams()) {
            return redirect()->route('team-tournament.view', $tournament);
        }

        // No id → the "Oficial" tab: the active official, else the last completed official.
        $tournament ??= Tournament::where('type', 'official')->where('format', 'individual')->where('status', '!=', 'completed')->latest()->first()
            ?? Tournament::where('type', 'official')->where('format', 'individual')->where('status', 'completed')->latest()->first();

        $tournamentDeck = $this->eligibleTournamentDeck();

        if (! $tournament) {
            return Inertia::render('Tournament/Show', [
                'tournament' => null,
                'has_tournament_deck' => (bool) $tournamentDeck,
                'tournament_deck' => $this->deckSummary($tournamentDeck),
                'my_entry_id' => null,
                'entries' => [],
                'standings' => [],
                'current_round_matches' => [],
                'bracket' => [],
                'can_create_tournament' => true,
                'can_manage' => false,
            ]);
        }

        $entries = $tournament->entries()->with('user:id,nickname,avatar_path')->get();
        $myEntry = $entries->firstWhere('user_id', auth()->id());

        $standings = $tournament->status !== 'registration'
            ? $this->standingsWithNicknames($tournament, $entries)
            : [];

        $currentRound = $tournament->rounds()
            ->where('number', $tournament->current_round)
            ->with('matches.entryOne.user:id,nickname,avatar_path', 'matches.entryTwo.user:id,nickname,avatar_path')
            ->first();

        return Inertia::render('Tournament/Show', [
            'tournament' => [
                'id' => $tournament->id,
                'name' => $tournament->name,
                'type' => $tournament->type,
                'status' => $tournament->status,
                'swiss_rounds' => $tournament->swiss_rounds,
                'cut_size' => $tournament->cut_size,
                'current_round' => $tournament->current_round,
                'champion_nickname' => $tournament->champion?->user?->nickname,
            ],
            'has_tournament_deck' => (bool) $tournamentDeck,
            'tournament_deck' => $this->deckSummary($tournamentDeck),
            'can_create_tournament' => $tournament->isOfficial() && $tournament->status === 'completed',
            'can_manage' => (bool) auth()->user()?->can('manage', $tournament),
            'my_entry_id' => $myEntry?->id,
            'entries' => $entries->map(fn ($entry) => [
                'id' => $entry->id,
                'has_payment_proof' => $entry->payment_proof_path !== null,
                'payment_proof_url' => $entry->setRelation('tournament', $tournament)->paymentProofUrl(auth()->user()),
                'nickname' => $entry->user->nickname,
                'avatar_url' => $entry->user->avatar_url,
            ])->values(),
            'standings' => $standings,
            'current_round_matches' => $currentRound
                ? $currentRound->matches->map(fn ($match) => [
                    'id' => $match->id,
                    'entry_one_id' => $match->entry_one_id,
                    'entry_one_nickname' => $match->entryOne->user->nickname,
                    'entry_one_avatar' => $match->entryOne->user->avatar_url,
                    'entry_two_id' => $match->entry_two_id,
                    'entry_two_nickname' => $match->entryTwo?->user->nickname,
                    'entry_two_avatar' => $match->entryTwo?->user->avatar_url,
                    'winner_entry_id' => $match->winner_entry_id,
                    'is_bye' => $match->is_bye,
                ])->values()
                : [],
            'bracket' => $this->buildBracket($tournament),
        ]);
    }

    private function buildBracket(Tournament $tournament): array
    {
        if (! in_array($tournament->status, ['elimination', 'completed'], true)) {
            return [];
        }

        return $tournament->rounds()->where('phase', 'elimination')->orderBy('number')
            ->with('matches.entryOne.user:id,nickname,avatar_path', 'matches.entryTwo.user:id,nickname,avatar_path')
            ->get()
            ->map(fn ($round) => [
                'number' => $round->number,
                'title' => $this->bracketTitle($round->matches->count()),
                'matches' => $round->matches->map(fn ($match) => [
                    'id' => $match->id,
                    'entry_one_id' => $match->entry_one_id,
                    'entry_one_nickname' => $match->entryOne->user->nickname,
                    'entry_one_avatar' => $match->entryOne->user->avatar_url,
                    'entry_two_id' => $match->entry_two_id,
                    'entry_two_nickname' => $match->entryTwo?->user->nickname,
                    'entry_two_avatar' => $match->entryTwo?->user->avatar_url,
                    'winner_entry_id' => $match->winner_entry_id,
                    'is_bye' => $match->is_bye,
                ])->values(),
            ])->values()->all();
    }

    private function bracketTitle(int $matchCount): string
    {
        return match (true) {
            $matchCount <= 1 => 'Final',
            $matchCount === 2 => 'Semifinal',
            $matchCount <= 4 => 'Cuartos',
            $matchCount <= 8 => 'Octavos',
            default => 'Ronda',
        };
    }

    public function clandestineIndex()
    {
        $tournaments = Tournament::where('type', 'clandestine')
            ->where('format', 'individual')
            ->with('createdBy:id,nickname')
            ->withCount('entries')
            // Active tournaments first, then most recently created.
            ->orderByRaw("CASE WHEN status = 'completed' THEN 1 ELSE 0 END")
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (Tournament $tournament) => [
                'id' => $tournament->id,
                'name' => $tournament->name,
                'status' => $tournament->status,
                'entries_count' => $tournament->entries_count,
                'creator_nickname' => $tournament->createdBy?->nickname,
            ]);

        return Inertia::render('Tournament/Clandestine/Index', ['tournaments' => $tournaments]);
    }

    public function history()
    {
        $tournaments = Tournament::where('type', 'official')
            ->where('status', 'completed')
            ->with('champion.user:id,nickname', 'champion.team:id,name')
            ->withCount('entries')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (Tournament $tournament) => [
                'id' => $tournament->id,
                'name' => $tournament->name,
                'format' => $tournament->format,
                'champion_nickname' => $this->entryName($tournament->champion),
                'entries_count' => $tournament->entries_count,
                'created_at' => $tournament->created_at->format('d/m/Y'),
            ]);

        return Inertia::render('Tournament/History', ['tournaments' => $tournaments]);
    }

    public function historyShow(Tournament $tournament)
    {
        abort_unless($tournament->status === 'completed', 404);

        $entries = $tournament->entries()->with('user:id,nickname,avatar_path', 'team:id,name,logo_path')->get()->keyBy('id');

        $standings = collect(TournamentStandings::forTournament($tournament))->map(fn ($row) => [
            ...$row,
            'nickname' => $this->entryName($entries->get($row['entry_id'])) ?? '?',
            'avatar_url' => $this->entryAvatar($entries->get($row['entry_id'])),
        ])->values();

        $rounds = $tournament->rounds()
            ->orderBy('number')
            ->with('matches')
            ->get()
            ->map(fn ($round) => [
                'number' => $round->number,
                'phase' => $round->phase,
                'matches' => $round->matches->map(fn ($match) => [
                    'id' => $match->id,
                    'entry_one_id' => $match->entry_one_id,
                    'entry_one_nickname' => $this->entryName($entries->get($match->entry_one_id)),
                    'entry_one_avatar' => $this->entryAvatar($entries->get($match->entry_one_id)),
                    'entry_two_id' => $match->entry_two_id,
                    'entry_two_nickname' => $this->entryName($entries->get($match->entry_two_id)),
                    'entry_two_avatar' => $this->entryAvatar($entries->get($match->entry_two_id)),
                    'winner_entry_id' => $match->winner_entry_id,
                    'is_bye' => $match->is_bye,
                ])->values(),
            ])->values();

        // La llave solo en torneos por equipos, igual que mientras se juegan.
        $bracket = $tournament->isTeams()
            ? $rounds->where('phase', 'elimination')->map(fn ($round) => [
                'number' => $round['number'],
                'title' => $this->bracketTitle($round['matches']->count()),
                'matches' => $round['matches'],
            ])->values()
            : [];

        return Inertia::render('Tournament/HistoryShow', [
            'tournament' => [
                'id' => $tournament->id,
                'name' => $tournament->name,
                'format' => $tournament->format,
                'champion_nickname' => $this->entryName($entries->get($tournament->champion_entry_id)),
            ],
            'standings' => $standings,
            'rounds' => $rounds,
            'bracket' => $bracket,
        ]);
    }

    /** An entry is a player in individual tournaments and a team in team tournaments. */
    private function entryName(?TournamentEntry $entry): ?string
    {
        return $entry?->team?->name ?? $entry?->user?->nickname;
    }

    private function entryAvatar(?TournamentEntry $entry): ?string
    {
        return $entry?->team?->logo_url ?? $entry?->user?->avatar_url;
    }

    /**
     * The user's deck marked for tournament play, only if it actually has at least one
     * combo — a deck marked as tournament but left empty doesn't count as "having a deck".
     */
    private function eligibleTournamentDeck()
    {
        return auth()->user()->decks()
            ->where('is_tournament_deck', true)
            ->whereHas('deckBeyblades')
            ->first();
    }

    private function deckSummary(?Deck $deck): ?array
    {
        if (! $deck) {
            return null;
        }

        return [
            'id' => $deck->id,
            'name' => $deck->name,
            'combos_count' => $deck->deckBeyblades()->count(),
        ];
    }

    private function standingsWithNicknames(Tournament $tournament, $entries): array
    {
        $nicknames = $entries->pluck('user.nickname', 'id');
        $avatars = $entries->pluck('user.avatar_url', 'id');
        $proofUrls = $entries->mapWithKeys(fn ($entry) => [
            $entry->id => $entry->setRelation('tournament', $tournament)->paymentProofUrl(auth()->user()),
        ]);

        return collect(TournamentStandings::forTournament($tournament))
            ->map(fn ($row) => [
                ...$row,
                'nickname' => $nicknames[$row['entry_id']] ?? '?',
                'avatar_url' => $avatars[$row['entry_id']] ?? null,
                'payment_proof_url' => $proofUrls[$row['entry_id']] ?? null,
                'has_payment_proof' => $entries->firstWhere('id', $row['entry_id'])?->payment_proof_path !== null,
            ])
            ->values()
            ->all();
    }
}
