<?php

namespace App\Http\Controllers;

use App\Actions\StoreGmailMessage;
use App\Enums\EmailFilingStatus;
use App\Http\Resources\EmailFilingResource;
use App\Models\EmailFiling;
use App\Models\EmailThread;
use App\Models\GmailAccount;
use App\Models\Matter;
use App\Support\Audit;
use App\Support\Gmail\Gmail;
use App\Support\Gmail\GmailAccessToken;
use App\Support\Gmail\GmailMessage;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Filing by hand (PRD F8: "file a specific email thread to a matter manually
 * when auto-matching is wrong or missing"), e.g. on a closed matter, or with
 * someone who isn't a contact yet.
 *
 * Searches go straight to the member's own Gmail and nothing from the results
 * is stored. Only the conversation they pick is saved.
 */
class EmailSearchController extends Controller
{
    public const MAX_RESULTS = 15;

    public function __construct(private Gmail $gmail, private GmailAccessToken $accessTokens) {}

    /** GET /api/matters/{matter}/emails/search?q=… — conversations in my Gmail matching a Gmail search. */
    public function search(Request $request, Matter $matter): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'max:200']]);

        return $this->withGmail($request, function (GmailAccount $account, string $accessToken) use ($matter, $data) {
            $ids = $this->gmail->searchMessageIds($accessToken, $data['q'], self::MAX_RESULTS * 2);

            // Several hits can be in one conversation: keep the newest message of each.
            $byThread = collect($this->gmail->messageSummaries($accessToken, $ids))
                ->sortByDesc(fn (GmailMessage $message) => $message->sentAt)
                ->unique(fn (GmailMessage $message) => $message->threadId)
                ->take(self::MAX_RESULTS);

            $filedHere = EmailThread::where('mailbox', $account->email)
                ->whereIn('gmail_thread_id', $byThread->pluck('threadId'))
                ->whereHas('filings', fn ($filing) => $filing->where('matter_id', $matter->id)->where('status', EmailFilingStatus::Filed))
                ->pluck('gmail_thread_id')
                ->flip();

            return response()->json(['data' => $byThread->map(fn (GmailMessage $message) => [
                'gmail_thread_id' => $message->threadId,
                'subject' => $message->subject,
                'from' => $message->from['name'] ?? $message->from['email'],
                'sent_at' => $message->sentAt->toIso8601String(),
                'snippet' => $message->snippet,
                'filed_on_this_matter' => $filedHere->has($message->threadId),
            ])->values()]);
        });
    }

    /** POST /api/matters/{matter}/emails — file one conversation from my Gmail on this matter. */
    public function store(Request $request, Matter $matter, StoreGmailMessage $store): JsonResponse
    {
        $data = $request->validate(['gmail_thread_id' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/']]);

        return $this->withGmail($request, function (GmailAccount $account, string $accessToken) use ($request, $matter, $store, $data) {
            try {
                $messageIds = $this->gmail->threadMessageIds($accessToken, $data['gmail_thread_id']);
            } catch (RequestException $e) {
                if ($e->response->notFound()) {
                    return response()->json(['message' => 'That conversation wasn’t found in your Gmail.'], 422);
                }
                throw $e;
            }

            // Fetch what we don't have yet. No suggestions for other matters: you chose this one.
            $known = StoreGmailMessage::knownIds($account);
            foreach ($messageIds as $messageId) {
                if (! isset($known[$messageId])) {
                    $store->handle($account, $this->gmail->message($accessToken, $messageId));
                }
            }

            $thread = EmailThread::where('mailbox', $account->email)->where('gmail_thread_id', $data['gmail_thread_id'])->first();
            if ($thread === null) {
                return response()->json(['message' => 'That conversation wasn’t found in your Gmail.'], 422);
            }

            $filing = EmailFiling::where('matter_id', $matter->id)->where('email_thread_id', $thread->id)->first();
            if ($filing?->status === EmailFilingStatus::Filed) {
                return response()->json(['message' => 'This conversation is already filed on this matter.'], 409);
            }

            $filing = DB::transaction(function () use ($request, $matter, $thread, $filing) {
                // A suggestion or a "not related" for this matter becomes filed: you've changed your mind.
                $filing ??= (new EmailFiling)->forceFill(['matter_id' => $matter->id, 'email_thread_id' => $thread->id]);
                $filing->forceFill(['status' => EmailFilingStatus::Filed, 'decided_by' => $request->user()->id, 'decided_at' => now()])->save();

                Audit::record('email.filed', $matter, metadata: [
                    'email_filing_id' => $filing->id,
                    'email_thread_id' => $thread->id,
                    'subject' => $thread->subject,
                    'by_hand' => true,
                ]);

                return $filing;
            });

            return EmailFilingResource::make($filing->load(EmailFilingController::listRelations()))->response()->setStatusCode(201);
        });
    }

    /**
     * Runs $action with my connected mailbox and a working token, or explains
     * why it can't (not connected, access lost, Gmail not answering).
     *
     * @param  callable(GmailAccount, string): JsonResponse  $action
     */
    private function withGmail(Request $request, callable $action): JsonResponse
    {
        $account = GmailAccount::where('user_id', $request->user()->id)->first();
        if ($account === null) {
            return response()->json(['message' => 'Connect your Gmail in Settings → Email first.'], 409);
        }

        $accessToken = $this->accessTokens->for($account);
        if ($accessToken === null) {
            return response()->json(['message' => 'Google stopped accepting our access. Reconnect your Gmail in Settings → Email.'], 409);
        }

        try {
            return $action($account, $accessToken);
        } catch (RequestException|ConnectionException) {
            return response()->json(['message' => 'Gmail didn’t answer. Please try again in a moment.'], 502);
        }
    }
}
