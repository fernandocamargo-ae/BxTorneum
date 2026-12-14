<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MonthlyChampion extends Model
{
    protected $guarded = [];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function tournament()
    {
        return $this->belongsTo(Tournament::class);
    }

    /** The deck the champion entry played in the linked tournament, as the combo cards expect it. */
    public function winningDeck(): ?array
    {
        $deck = $this->tournament?->champion?->deck;
        if (! $deck) {
            return null;
        }

        return [
            'name' => $deck->name,
            'tournament_name' => $this->tournament->name,
            'combos' => $deck->deckBeyblades->sortBy('position')->values()
                ->map(fn ($combo) => ['line' => $combo->line, 'parts' => $combo->partsBySlot()])
                ->all(),
        ];
    }
}
