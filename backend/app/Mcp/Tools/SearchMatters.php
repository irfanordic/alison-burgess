<?php

namespace App\Mcp\Tools;

use App\Enums\PracticeArea;
use App\Models\Matter;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('search_matters')]
#[Description('Find the firm’s matters (legal cases) by title, reference (e.g. "2026-0007"), docket number or the name of a person on the matter. Returns at most 25, newest first. Use the reference with get_matter to see one in full.')]
#[IsReadOnly]
class SearchMatters extends FirmTool
{
    public const LIMIT = 25;

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Words to look for. Leave out to list recent matters.'),
            'practice_area' => $schema->string()->enum(array_column(PracticeArea::cases(), 'value'))->description('Only matters in this practice area.'),
            'status' => $schema->string()->enum([Matter::STATUS_OPEN, Matter::STATUS_CLOSED, 'all'])->default(Matter::STATUS_OPEN)->description('Open matters by default.'),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $input = $request->validate([
            'query' => ['nullable', 'string', 'max:100'],
            'practice_area' => ['nullable', Rule::enum(PracticeArea::class)],
            'status' => ['nullable', Rule::in([Matter::STATUS_OPEN, Matter::STATUS_CLOSED, 'all'])],
        ]);
        $status = $input['status'] ?? Matter::STATUS_OPEN;

        $matters = Matter::query()
            ->when($input['query'] ?? null, fn ($query, string $term) => $query->search($term))
            ->when($input['practice_area'] ?? null, fn ($query, string $area) => $query->where('practice_area', $area))
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->with('stage:id,name')
            ->orderByDesc('opened_on')
            ->orderByDesc('id')
            ->limit(self::LIMIT)
            ->get();

        return Response::json([
            'matters' => $matters->map(fn (Matter $matter) => [
                'reference' => $matter->reference,
                'title' => $matter->title,
                'practice_area' => $matter->practice_area->label(),
                'stage' => $matter->stage?->name,
                'status' => $matter->status,
                'opened_on' => $matter->opened_on?->format('Y-m-d'),
            ])->all(),
        ]);
    }
}
