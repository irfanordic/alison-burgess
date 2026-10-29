<?php

namespace App\Http\Controllers;

use App\Http\Requests\ContactRequest;
use App\Http\Resources\ContactResource;
use App\Models\Contact;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Contacts of the current firm. Route model binding goes through the tenant
 * scope, so another firm's contact is simply "not found" (404).
 */
class ContactController extends Controller
{
    /** GET /api/contacts?q=rivera&archived=1&page=2 */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'archived' => ['nullable', 'boolean'],
        ]);

        $contacts = Contact::query()
            ->when(! $request->boolean('archived'), fn ($query) => $query->active())
            ->when($request->filled('q'), fn ($query) => $query->search($request->string('q')->trim()))
            ->orderBy('display_name')
            ->paginate(25)
            ->withQueryString();

        return ContactResource::collection($contacts);
    }

    public function store(ContactRequest $request): JsonResponse
    {
        $contact = DB::transaction(function () use ($request) {
            $contact = Contact::create($request->contactData());
            Audit::record('contact.created', $contact, after: ['display_name' => $contact->display_name]);

            return $contact;
        });

        return ContactResource::make($contact)->response()->setStatusCode(201);
    }

    public function show(Contact $contact): ContactResource
    {
        // "One person across the years": every matter they've been part of, newest first.
        return ContactResource::make($contact->load([
            'participations' => fn ($query) => $query->latest('id'),
            'participations.matter:id,reference,title,status,practice_area',
        ]));
    }

    public function update(ContactRequest $request, Contact $contact): ContactResource
    {
        DB::transaction(function () use ($request, $contact) {
            $contact->fill($request->contactData());

            if (! $contact->isDirty()) {
                return;
            }

            $original = $contact->getRawOriginal();
            $contact->save();

            // Ask what actually changed *after* saving: display_name is derived in the saving hook.
            $changed = array_keys(Arr::except($contact->getChanges(), ['updated_at']));

            Audit::record('contact.updated', $contact,
                before: Arr::only($original, $changed),
                after: Arr::only($contact->getAttributes(), $changed),
            );
        });

        return ContactResource::make($contact->refresh());
    }

    /** Archive instead of delete: legal records are kept. */
    public function destroy(Contact $contact): JsonResponse
    {
        if ($contact->archived_at === null) {
            DB::transaction(function () use ($contact) {
                $contact->forceFill(['archived_at' => now()])->save();
                Audit::record('contact.archived', $contact);
            });
        }

        return response()->json(null, 204);
    }
}
