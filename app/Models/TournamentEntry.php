<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class TournamentEntry extends Model
{
    protected $guarded = [];

    public function tournament()
    {
        return $this->belongsTo(Tournament::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function team()
    {
        return $this->belongsTo(Team::class);
    }

    /** Payment receipts are private: only the player and whoever runs the tournament may open them. */
    public function paymentProofVisibleTo(?User $viewer): bool
    {
        return $this->payment_proof_path !== null && $viewer !== null
            && ($viewer->id === $this->user_id || $viewer->can('manage', $this->tournament));
    }

    public function paymentProofUrl(?User $viewer): ?string
    {
        return $this->paymentProofVisibleTo($viewer)
            ? route('tournament.entries.payment-proof', [$this->tournament_id, $this->id], false)
            : null;
    }

    public function storePaymentProof(\Illuminate\Http\UploadedFile $photo): void
    {
        $previous = $this->payment_proof_path;
        $this->update(['payment_proof_path' => $photo->store('payment-proofs', 'local')]);
        if ($previous) {
            Storage::disk('local')->delete($previous);
        }
    }

    public function deleteWithPaymentProof(): void
    {
        if ($this->payment_proof_path) {
            Storage::disk('local')->delete($this->payment_proof_path);
        }
        $this->delete();
    }

    public function deck()
    {
        // Un deck borrado después de jugar sigue formando parte del historial del torneo.
        return $this->belongsTo(Deck::class)->withTrashed();
    }
}
