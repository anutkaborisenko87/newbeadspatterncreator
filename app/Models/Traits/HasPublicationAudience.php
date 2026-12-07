<?php

namespace App\Models\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

trait HasPublicationAudience
{
    public function audienceAllows(?int $viewer): bool
    {
        return !$this->subscribers_only || ($viewer !== null && (
            (int) $this->user_id === $viewer || DB::table('subscriptions')
                ->where('subscriber_id', $viewer)->where('author_id', $this->user_id)->exists()
        ));
    }

    public function scopeForAudience(Builder $query, ?int $viewer): Builder
    {
        return $query->where(function (Builder $audience) use ($viewer) {
            $audience->where('subscribers_only', false);
            if ($viewer !== null) {
                $audience->orWhere('user_id', $viewer)->orWhereIn('user_id', DB::table('subscriptions')
                    ->select('author_id')->where('subscriber_id', $viewer));
            }
        });
    }
}
