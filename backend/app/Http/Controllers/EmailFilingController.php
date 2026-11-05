<?php

namespace App\Http\Controllers;

use App\Enums\EmailFilingStatus;
use App\Http\Resources\EmailFilingResource;
use App\Models\EmailFiling;
use App\Models\Matter;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

/**
 * Emails on a matter. Filed threads are part of the case file, so everyone in
 * the firm can read them. A suggestion is private to the person whose mailbox
 * it came from until they file it: only they can tell whether "an email with
 * Maria" is about her mother's case or a personal note.
 */
class EmailFilingController extends Controller
{
    /**
     * What a thread row in the list needs: counts and the latest message's preview, not every body.
     *
     * @return array<string|int, mixed>
     */
    public static function listRelations(): array
    {
        return [
            'decider:id,name',
            'thread' => fn ($thread) => $thread->withCount('messages'),
            'thread.owner:id,name',
            'thread.latestMessage' => fn ($message) => $message->select('email_messages.id', 'email_messages.email_thread_id', 'snippet', 'from_name', 'from_email', 'sent_at'),
        ];
    }

    /** GET /api/matters/{matter}/emails — filed threads, plus my suggestions; newest first. */
    public function index(Request $request, Matter $matter): AnonymousResourceCollection
    {
        $filings = $matter->emailFilings()
            ->visibleTo($request->user())
            ->with(self::listRelations())
            ->join('email_threads', 'email_threads.id', '=', 'email_filings.email_thread_id')
            ->orderByDesc('email_threads.last_message_at')
            ->orderByDesc('email_filings.id')
            ->select('email_filings.*')
            ->get();

        return EmailFilingResource::collection($filings);
    }

    /** GET /api/email-filings/{filing} — one thread with all its messages. */
    public function show(Request $request, EmailFiling $filing): EmailFilingResource
    {
        self::ensureVisible($request, $filing);

        return EmailFilingResource::make($filing->load([...self::listRelations(), 'thread.messages']));
    }

    /** POST /api/email-filings/{filing}/file — "yes, this belongs to the case file". */
    public function file(Request $request, EmailFiling $filing): EmailFilingResource|JsonResponse
    {
        return $this->decide($request, $filing, EmailFilingStatus::Filed, 'email.filed');
    }

    /** POST /api/email-filings/{filing}/dismiss — "not related"; it won't be suggested again. */
    public function dismiss(Request $request, EmailFiling $filing): EmailFilingResource|JsonResponse
    {
        return $this->decide($request, $filing, EmailFilingStatus::Dismissed, 'email.dismissed');
    }

    /**
     * POST /api/email-filings/{filing}/unfile — filed on the wrong matter: take it off.
     * It becomes "not related", so it isn't suggested for this matter again. The emails
     * stay stored, and attachments already saved to Documents stay there.
     */
    public function unfile(Request $request, EmailFiling $filing): EmailFilingResource|JsonResponse
    {
        self::ensureVisible($request, $filing);

        if ($filing->status !== EmailFilingStatus::Filed) {
            return response()->json(['message' => 'This email isn’t filed on this matter.'], 409);
        }

        DB::transaction(function () use ($request, $filing) {
            $filing->forceFill([
                'status' => EmailFilingStatus::Dismissed,
                'decided_by' => $request->user()->id,
                'decided_at' => now(),
            ])->save();

            Audit::record('email.unfiled', $filing->matter, metadata: [
                'email_filing_id' => $filing->id,
                'email_thread_id' => $filing->email_thread_id,
                'subject' => $filing->thread->subject,
            ]);
        });

        return EmailFilingResource::make($filing->load(self::listRelations()));
    }

    private function decide(Request $request, EmailFiling $filing, EmailFilingStatus $status, string $action): EmailFilingResource|JsonResponse
    {
        self::ensureVisible($request, $filing);

        if ($filing->status !== EmailFilingStatus::Suggested) {
            return response()->json(['message' => 'This email was already filed.'], 409);
        }

        DB::transaction(function () use ($request, $filing, $status, $action) {
            $filing->forceFill(['status' => $status, 'decided_by' => $request->user()->id, 'decided_at' => now()])->save();

            Audit::record($action, $filing->matter, metadata: [
                'email_filing_id' => $filing->id,
                'email_thread_id' => $filing->email_thread_id,
                'subject' => $filing->thread->subject,
            ]);
        });

        return EmailFilingResource::make($filing->load(self::listRelations()));
    }

    /**
     * 404, not 403, for someone else's suggestion: we don't even confirm it exists.
     * (Another firm's filings are already a 404: the tenant scope hides them.)
     */
    public static function ensureVisible(Request $request, EmailFiling $filing): void
    {
        abort_unless(EmailFiling::whereKey($filing->id)->visibleTo($request->user())->exists(), 404);
    }
}
