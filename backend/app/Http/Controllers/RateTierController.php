<?php

namespace App\Http\Controllers;

use App\Enums\TimeRounding;
use App\Models\RateTier;
use App\Support\Audit;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * The firm's hourly rates and how time is rounded. People who handle billing
 * can see them; only owners can change them.
 */
class RateTierController extends Controller
{
    /** GET /api/rate-tiers — active tiers plus the rounding rule. */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('view-billing');

        return response()->json($this->payload($request));
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('manage-firm-settings');
        $data = $request->validate($this->rules($request));

        DB::transaction(function () use ($request, $data) {
            $tier = RateTier::create($data);
            // The first tier is the default, so there's always a rate to fall back on.
            $this->makeDefaultIf($tier, $request->boolean('is_default') || RateTier::firmDefault() === null);
            Audit::record('rate_tier.created', $tier, after: Arr::only($tier->getAttributes(), ['name', 'hourly_rate_cents', 'is_default']));
        });

        return response()->json($this->payload($request), 201);
    }

    /**
     * PUT /api/rate-tiers/{rateTier} — a new rate applies to time logged from now on.
     * Existing entries keep the rate they were logged at.
     */
    public function update(Request $request, RateTier $rateTier): JsonResponse
    {
        Gate::authorize('manage-firm-settings');
        abort_if($rateTier->archived_at !== null, 404);
        $data = $request->validate($this->rules($request, $rateTier));

        DB::transaction(function () use ($request, $rateTier, $data) {
            $original = $rateTier->getRawOriginal();
            $rateTier->fill($data)->save();
            $changed = array_keys(Arr::except($rateTier->getChanges(), ['updated_at']));

            if ($request->boolean('is_default') && ! $rateTier->is_default) {
                $this->makeDefaultIf($rateTier, true);
                $changed[] = 'is_default';
            }

            if ($changed) {
                Audit::record('rate_tier.updated', $rateTier, before: Arr::only($original, $changed), after: Arr::only($rateTier->getAttributes(), $changed));
            }
        });

        return response()->json($this->payload($request));
    }

    /** POST /api/rate-tiers/{rateTier}/archive — no longer offered; matters using it keep it. */
    public function archive(Request $request, RateTier $rateTier): JsonResponse
    {
        Gate::authorize('manage-firm-settings');

        if ($rateTier->is_default) {
            return response()->json(['message' => 'Make another tier the default before archiving this one.'], 409);
        }

        DB::transaction(function () use ($rateTier) {
            $rateTier->forceFill(['archived_at' => now()])->save();
            Audit::record('rate_tier.archived', $rateTier, before: ['name' => $rateTier->name]);
        });

        return response()->json($this->payload($request));
    }

    /** PUT /api/settings/time-rounding — how timers and typed-in minutes become tenths of an hour. */
    public function rounding(Request $request): JsonResponse
    {
        Gate::authorize('manage-firm-settings');
        $data = $request->validate(['rounding' => ['required', Rule::enum(TimeRounding::class)]]);

        $firm = $request->user()->currentFirm;
        $before = $firm->time_rounding->value;

        DB::transaction(function () use ($firm, $before, $data) {
            $firm->forceFill(['time_rounding' => $data['rounding']])->save();
            Audit::record('firm.time_rounding_changed', $firm, before: ['rounding' => $before], after: ['rounding' => $data['rounding']]);
        });

        return response()->json($this->payload($request));
    }

    /** Exactly one default per firm: clear the old one first (the partial unique index enforces it). */
    private function makeDefaultIf(RateTier $tier, bool $makeDefault): void
    {
        if (! $makeDefault || $tier->is_default) {
            return;
        }

        RateTier::query()->where('is_default', true)->update(['is_default' => false]);
        $tier->forceFill(['is_default' => true])->save();
    }

    /** @return array<string, array<mixed>> */
    private function rules(Request $request, ?RateTier $tier = null): array
    {
        return [
            'name' => ['required', 'string', 'max:60', Rule::unique('rate_tiers', 'name')
                ->where(fn (Builder $query) => $query->where('firm_id', $request->user()->current_firm_id)->whereNull('archived_at'))
                ->ignore($tier)],
            'hourly_rate_cents' => ['required', 'integer', 'min:0', 'max:10000000'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, mixed> */
    private function payload(Request $request): array
    {
        $rounding = $request->user()->currentFirm->time_rounding;

        return [
            'data' => RateTier::query()->active()->orderByDesc('is_default')->orderBy('name')->get()
                ->map(fn (RateTier $tier) => Arr::only($tier->toArray(), ['id', 'name', 'hourly_rate_cents', 'is_default'])),
            'rounding' => $rounding->value,
            'rounding_options' => collect(TimeRounding::cases())->map(fn (TimeRounding $case) => ['value' => $case->value, 'label' => $case->label()]),
        ];
    }
}
