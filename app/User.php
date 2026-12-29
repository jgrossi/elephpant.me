<?php

namespace App;

use App\Jobs\SyncCollectorSearchDocument;
use Creativeorange\Gravatar\Facades\Gravatar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property-read EloquentCollection<int, Elephpant> $elephpants
 * @property EloquentCollection<int, Elephpant>|null $elephpantsInterested
 * @property \Carbon\Carbon|null                     $last_update
 * @property int|null                                $elephpants_total
 * @property int|null                                $elephpants_unique
 * @property int|null                                $rank
 */
class User extends Authenticatable
{
    use HasApiTokens;
    use HasFactory;
    use Notifiable;

    #[\Override]
    protected $fillable = [
        'name', 'email', 'password', 'country_code', 'x_handle', 'username', 'mastodon', 'bluesky', 'github',
    ];

    #[\Override]
    protected $hidden = [
        'password', 'remember_token',
    ];

    #[\Override]
    protected $casts = [
        'email_verified_at' => 'datetime',
    ];

    public function scopeNotLoggedIn(Builder $query)
    {
        return $query->where('id', '<>', auth()->id());
    }

    public function scopePublic(Builder $query)
    {
        return $query->where('is_public', true);
    }

    public function canHerdBeViewedBy(?self $viewer): bool
    {
        return $this->is_public || $viewer?->is($this);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsToMany<Elephpant, $this>
     */
    public function elephpants(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Elephpant::class)
            ->withPivot('quantity')
            ->withTimestamps();
    }

    public function elephpantsToTrade(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->elephpants()
            ->wherePivot('quantity', '>', 1);
    }

    public function getLastMessageWith(User $otherUser): ?Message
    {
        return Message::query()
            ->where(function ($q) use ($otherUser): void {
                $q->where('sender_id', $this->id)
                    ->where('receiver_id', $otherUser->id);
            })
            ->orWhere(function ($q) use ($otherUser): void {
                $q->where('sender_id', $otherUser->id)
                    ->where('receiver_id', $this->id);
            })
            ->orderByDesc('id')
            ->first();
    }

    public function elephpantsWithQuantity(): Collection
    {
        return $this->elephpants()
            ->pluck('elephpant_user.quantity', 'elephpants.id');
    }

    public function adopt(Elephpant $elephpant, int $quantity): void
    {
        $owned = $this->elephpants()
            ->whereElephpantId($elephpant->id)
            ->first();

        if ($owned !== null) {
            if ($quantity > 0) {
                $this->elephpants()->updateExistingPivot($elephpant->id, ['quantity' => $quantity], false);

                if (($owned->pivot->quantity > 1) !== ($quantity > 1)) {
                    $this->syncSearchDocument();
                }

                return;
            }

            $this->elephpants()->detach($elephpant->id);
            $this->syncSearchDocument();

            return;
        }

        if ($quantity > 0) {
            $this->elephpants()->attach($elephpant->id, ['quantity' => $quantity]);
            $this->syncSearchDocument();
        }
    }

    /**
     * The search index knows which elePHPants a collector owns and which of them are doubles. It is told when
     * that changes; one double more or less of an elePHPant that stays a double changes nothing.
     */
    private function syncSearchDocument(): void
    {
        if (config('batteryincluded.driver') === 'batteryincluded') {
            SyncCollectorSearchDocument::dispatch($this->id);
        }
    }

    /**
     * Memoized Gravatar existence check for this model instance.
     */
    private ?bool $gravatarExists = null;

    /**
     * Whether the user has an image-based avatar (Gravatar or X).
     * When false, use Flux avatar with initials and color="auto" instead.
     */
    public function hasAvatarImage(): bool
    {
        return filled($this->x_handle) || $this->gravatarExists();
    }

    /**
     * Get the user avatar URL.
     */
    public function avatar(): string
    {
        if (filled($this->x_handle)) {
            return sprintf('https://api.microlink.io/?url=https://twitter.com/%s&embed=image.url', $this->x_handle);
        }

        if ($this->gravatarExists()) {
            return Gravatar::get($this->email);
        }

        return 'https://ui-avatars.com/api/?name='.urlencode($this->name);
    }

    /**
     * Avatar image URL that can be resolved without remote lookups.
     * Use this in list UIs; fall back to Flux initials when null.
     */
    public function localAvatarUrl(): ?string
    {
        if (! filled($this->x_handle)) {
            return null;
        }

        return sprintf('https://api.microlink.io/?url=https://twitter.com/%s&embed=image.url', $this->x_handle);
    }

    /**
     * Whether a Gravatar exists for this user's email.
     *
     * Results are memoized on the instance and cached to avoid repeated
     * HTTP round-trips (Gravatar::exists performs a remote request).
     */
    protected function gravatarExists(): bool
    {
        if ($this->gravatarExists !== null) {
            return $this->gravatarExists;
        }

        $email = $this->email;

        if ($email === '') {
            return $this->gravatarExists = false;
        }

        $cacheKey = 'gravatar-exists:'.hash('sha256', Str::lower(trim($email)));

        return $this->gravatarExists = Cache::remember(
            $cacheKey,
            now()->addWeek(),
            static fn (): bool => Gravatar::exists($email),
        );
    }

    /**
     * Build the canonical profile URL for the user's Mastodon handle.
     *
     * Full `@user@instance` handles resolve to that instance; bare handles
     * fall back to mastodon.social.
     */
    public function mastodonUrl(): ?string
    {
        if (! $this->mastodon) {
            return null;
        }

        $handle = ltrim($this->mastodon, '@');

        if (str_contains($handle, '@')) {
            [$user, $instance] = explode('@', $handle, 2);

            if ($user !== '' && $instance !== '') {
                return sprintf('https://%s/@%s', $instance, $user);
            }
        }

        return 'https://mastodon.social/@'.$handle;
    }

    /**
     * Build the profile URL for the user's Bluesky handle.
     */
    public function blueskyUrl(): ?string
    {
        if (! $this->bluesky) {
            return null;
        }

        return 'https://bsky.app/profile/'.ltrim($this->bluesky, '@');
    }

    /**
     * Build the profile URL for the user's GitHub username.
     */
    public function githubUrl(): ?string
    {
        if (! $this->github) {
            return null;
        }

        return 'https://github.com/'.ltrim($this->github, '@');
    }

    public static function generateUsername(User $user): string
    {
        $username = $user->x_handle ?: Str::slug($user->name);
        $count = 1;

        while (User::whereUsername($username)->exists()) {
            $username .= $count;
            $count++;
        }

        return $username;
    }
}
