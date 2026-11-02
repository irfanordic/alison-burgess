<?php

namespace App\Http\Resources;

use App\Models\EmailFiling;
use App\Models\EmailMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A thread on a matter. The messages are only included when loaded (one thread
 * opened), so the list stays small.
 *
 * @mixin EmailFiling
 */
class EmailFilingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $thread = $this->thread;

        return [
            'id' => $this->id,
            'matter_id' => $this->matter_id,
            'status' => $this->status->value,
            'decided_by' => $this->decider?->name,
            'decided_at' => $this->decided_at?->toIso8601String(),
            'thread' => [
                'id' => $thread->id,
                'subject' => $thread->subject,
                'mailbox' => $thread->mailbox,
                'owner' => $thread->owner?->name,
                'last_message_at' => $thread->last_message_at->toIso8601String(),
                'message_count' => $thread->messages_count,
                'snippet' => $thread->latestMessage?->snippet,
                'from' => $thread->latestMessage ? ($thread->latestMessage->from_name ?? $thread->latestMessage->from_email) : null,
            ],
            'messages' => $this->when($thread->relationLoaded('messages'), fn () => $thread->messages->map(fn (EmailMessage $message) => [
                'id' => $message->id,
                'from_name' => $message->from_name,
                'from_email' => $message->from_email,
                'to' => $message->to,
                'cc' => $message->cc,
                'subject' => $message->subject,
                'sent_at' => $message->sent_at->toIso8601String(),
                'body_text' => $message->body_text,
                'attachments' => array_map(fn (array $attachment) => [
                    'filename' => $attachment['filename'],
                    'mime_type' => $attachment['mime_type'],
                    'size' => $attachment['size'],
                ], $message->attachments),
            ])->all()),
        ];
    }
}
