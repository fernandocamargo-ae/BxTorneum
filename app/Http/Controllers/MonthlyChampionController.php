<?php

namespace App\Http\Controllers;

use App\Models\MonthlyChampion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;

class MonthlyChampionController extends Controller
{
    /**
     * Spanish month names mapped to their calendar number, used to order
     * champions chronologically regardless of how the label was typed.
     */
    private const MONTHS = [
        'enero' => 1, 'febrero' => 2, 'marzo' => 3, 'abril' => 4,
        'mayo' => 5, 'junio' => 6, 'julio' => 7, 'agosto' => 8,
        'septiembre' => 9, 'setiembre' => 9, 'octubre' => 10,
        'noviembre' => 11, 'diciembre' => 12,
    ];

    public function index()
    {
        $groups = MonthlyChampion::with('user:id,nickname,avatar_path', 'tournament.champion.deck.deckBeyblades.parts')->orderBy('id')->get()
            ->map(function (MonthlyChampion $champion) {
                $label = (string) $champion->month;
                $normalized = Str::lower(Str::ascii($label));

                preg_match('/(\d{4})/', $label, $matches);
                $year = isset($matches[1]) ? (int) $matches[1] : (int) $champion->created_at->format('Y');

                $monthIndex = 13; // unknown month names sort last within their year
                foreach (self::MONTHS as $name => $number) {
                    if (str_contains($normalized, $name)) {
                        $monthIndex = $number;
                        break;
                    }
                }

                // Month name without the year, for display under a year heading.
                $monthName = trim(preg_replace('/\s*\d{4}\s*/', ' ', $label)) ?: $label;

                return [
                    'id' => $champion->id,
                    'month' => $label,
                    'month_name' => $monthName,
                    'title' => $champion->title,
                    'champion_nickname' => $champion->user?->nickname ?? $champion->champion_nickname,
                    'player_id' => $champion->user?->id,
                    'avatar_url' => $champion->user?->avatar_url,
                    'deck' => $champion->winningDeck(),
                    'message' => $champion->message,
                    'year' => $year,
                    'month_index' => $monthIndex,
                ];
            })
            ->groupBy('year')
            ->map(fn ($items, $year) => [
                'year' => (int) $year,
                'champions' => $items
                    ->sortBy('month_index')
                    ->values()
                    ->map(fn ($item) => collect($item)->except(['year', 'month_index'])->all())
                    ->all(),
            ])
            ->sortByDesc('year')
            ->values()
            ->all();

        return Inertia::render('MonthlyChampions/Index', ['groups' => $groups]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'month' => ['required', 'string', 'max:60'],
            'champion_nickname' => ['nullable', 'string', 'max:60'],
            'title' => ['nullable', 'string', 'max:60'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'tournament_id' => ['nullable', 'integer', 'exists:tournaments,id'],
            'message' => ['nullable', 'string', 'max:2000'],
        ]);

        MonthlyChampion::create([
            'month' => $data['month'],
            'title' => $data['title'] ?? null,
            'user_id' => $data['user_id'] ?? null,
            'tournament_id' => $data['tournament_id'] ?? null,
            'message' => $data['message'] ?? null,
            'champion_nickname' => $data['champion_nickname'] ?? null,
            'image_path' => null,
        ]);

        return back()->with('success', 'Campeón mensual agregado.');
    }
}
