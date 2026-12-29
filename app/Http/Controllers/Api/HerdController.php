<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\User;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\Response;
use Knuckles\Scribe\Attributes\ResponseField;
use Knuckles\Scribe\Attributes\UrlParam;

#[Group('Herds', "A single collector's herd of elePHPants.")]
class HerdController extends Controller
{
    #[Endpoint(
        title: "Get a collector's herd",
        description: 'Returns the full herd of a registered collector, including statistics and collected elePHPants. 403s if the herd is private.',
    )]
    #[UrlParam('username', 'string', 'Collector username.', example: 'john')]
    #[Response(content: ['message' => 'This herd is private.'], status: 403, description: 'The herd is marked private by its owner.')]
    #[Response(content: ['message' => 'No query results for model [' . \App\User::class . '].'], status: 404, description: 'No collector with that username.')]
    #[Response(content: ['message' => 'Server Error'], status: 500, description: 'Unexpected server error.')]
    #[ResponseField('country', 'string', 'ISO 3166-1 alpha-3 country code.')]
    #[ResponseField('updated_at', 'string', 'When the collector last updated their herd (add, remove or change a quantity). Null if the herd is empty.')]
    #[ResponseField('stats.total', 'integer', 'Total elePHPants held, including spares.')]
    #[ResponseField('stats.unique', 'integer', 'Distinct elePHPant species held.')]
    #[ResponseField('stats.spare', 'integer', 'Extra copies beyond one of each species held (total - unique).')]
    #[ResponseField('elephpants[].quantity', 'integer', 'How many of this elePHPant the collector owns.')]
    public function show(string $username): JsonResponse
    {
        $user = User::with('elephpants')
            ->whereUsername($username)
            ->firstOrFail();

        if (! $user->is_public) {
            abort(403, 'This herd is private.');
        }

        $herdChangedAt = $this->herdChangedAt($user);

        return $this->herdResponse($user, $herdChangedAt)
            ->setLastModified($this->lastModified($user, $herdChangedAt));
    }

    #[Endpoint(
        title: 'Get your own herd',
        description: "Returns the authenticated collector's herd in the same format as the public herd endpoint, also when the herd is private.",
        authenticated: true,
    )]
    #[Response(content: ['message' => 'Unauthenticated.'], status: 401, description: 'Missing or invalid token.')]
    public function me(Request $request): JsonResponse
    {
        return $this->herdResponse($request->user()->load('elephpants'));
    }

    private function herdChangedAt(User $user): ?CarbonInterface
    {
        $lastUpdate = $user->elephpants()->max('elephpant_user.updated_at');

        return $lastUpdate ? Carbon::parse($lastUpdate) : null;
    }

    private function herdResponse(User $user, ?CarbonInterface $herdChangedAt = null): JsonResponse
    {
        $herdChangedAt ??= $this->herdChangedAt($user);

        $elephpantsWithQuantity = $user->elephpantsWithQuantity()->toArray();
        $unique = count($elephpantsWithQuantity);
        $total = array_sum($elephpantsWithQuantity);

        $elephpants = $user->elephpants
            ->sortBy('year')
            ->map(fn ($elephpant): array => [
                'id'          => $elephpant->id,
                'format'      => $elephpant->format,
                'name'        => $elephpant->name,
                'description' => $elephpant->description,
                'sponsor'     => $elephpant->sponsor,
                'year'        => $elephpant->year,
                'color'       => $elephpant->color,
                'image_url'   => $elephpant->image ? asset('storage/elephpants/'.$elephpant->image) : null,
                'quantity'    => $elephpant->pivot->quantity,
            ])
            ->values();

        return response()->json([
            'username'   => $user->username,
            'name'       => $user->name,
            'avatar'     => $user->avatar(),
            'country'    => $user->country_code,
            'x_handle'   => $user->x_handle,
            'mastodon'   => $user->mastodon,
            'bluesky'    => $user->bluesky,
            'github'     => $user->github,
            'herd_url'   => route('herds.show', $user->username),
            'updated_at' => $herdChangedAt?->toIso8601String(),
            'stats'      => [
                'total'  => $total,
                'unique' => $unique,
                'spare'  => $total - $unique,
            ],
            'elephpants' => $elephpants,
        ]);
    }

    /**
     * The newest of the two things this response is made of: the herd itself, and the
     * profile around it. Taking only the herd would serve a stale 304 after a rename.
     */
    private function lastModified(User $user, ?CarbonInterface $herdChangedAt): CarbonInterface
    {
        $profileChangedAt = $user->updated_at ?? $herdChangedAt ?? Carbon::now();

        return $herdChangedAt?->greaterThan($profileChangedAt)
            ? $herdChangedAt
            : $profileChangedAt;
    }
}
