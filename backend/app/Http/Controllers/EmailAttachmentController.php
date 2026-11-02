<?php

namespace App\Http\Controllers;

use App\Actions\SaveEmailAttachment;
use App\Enums\EmailFilingStatus;
use App\Http\Resources\DocumentResource;
use App\Models\EmailFiling;
use App\Models\GmailAccount;
use App\Support\Gmail\Gmail;
use App\Support\Gmail\GmailAccessToken;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/email-filings/{filing}/attachments — save one attachment of a filed
 * email as a document on the same matter.
 *
 * We only store attachment *names* when syncing, so the file is fetched from
 * Gmail now, with the token of the mailbox it came from. Anyone in the firm may
 * do this for a filed email: by filing it, the mailbox owner made it part of
 * the shared case file.
 */
class EmailAttachmentController extends Controller
{
    public function __invoke(Request $request, EmailFiling $filing, Gmail $gmail, GmailAccessToken $accessTokens, SaveEmailAttachment $save): JsonResponse
    {
        EmailFilingController::ensureVisible($request, $filing);

        $data = $request->validate([
            'message_id' => ['required', 'integer'],
            'index' => ['required', 'integer', 'min:0'],
            'folder' => ['nullable', 'string', 'max:80'],
        ]);

        if ($filing->status !== EmailFilingStatus::Filed) {
            return response()->json(['message' => 'File the email on the matter first.'], 409);
        }

        $message = $filing->thread->messages()->whereKey($data['message_id'])->first();
        $attachment = $message?->attachments[$data['index']] ?? null;
        abort_if($attachment === null, 404);

        if ($attachment['size'] > DocumentController::MAX_KILOBYTES * 1024) {
            return response()->json(['message' => 'That attachment is over 50 MB, the most a document can be.'], 422);
        }

        $account = GmailAccount::find($filing->thread->gmail_account_id);
        $accessToken = $account ? $accessTokens->for($account) : null;
        if ($accessToken === null) {
            return response()->json(['message' => 'The Gmail this email came from is disconnected, so its attachments can’t be fetched. Reconnecting it fixes that.'], 409);
        }

        try {
            $bytes = $gmail->attachment($accessToken, $message->gmail_message_id, $attachment['attachment_id']);
        } catch (RequestException|ConnectionException) {
            return response()->json(['message' => 'Gmail didn’t answer. Please try again in a moment.'], 502);
        }

        $document = $save->handle($request->user(), $filing, $message, $attachment, $bytes, $data['folder'] ?? null);

        return DocumentResource::make($document->load('versions.uploader:id,name'))->response()->setStatusCode(201);
    }
}
