<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Gmail (F8): a member connects their Google account, and emails with a
     * matter's people are suggested for (or filed on) that matter.
     *
     * We only ever store emails that involve someone on a matter. The rest of
     * the mailbox is never downloaded: the search we send Google already names
     * the addresses we care about.
     */
    public function up(): void
    {
        // One connected Google account per member per firm. The tokens are the keys
        // to someone's mailbox, so they're encrypted (see GmailAccount's casts) and
        // deleted the moment the member disconnects.
        Schema::create('gmail_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firm_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('email', 255); // the Google address, e.g. alison@gmail.com
            $table->text('access_token'); // encrypted; works for about an hour
            $table->text('refresh_token'); // encrypted; gets a new access token
            $table->timestampTz('token_expires_at');
            $table->timestampTz('last_synced_at')->nullable();
            // Set when Google stops accepting our tokens (the member revoked access in
            // their Google account). Syncing pauses until they reconnect.
            $table->timestampTz('needs_reconnect_at')->nullable();
            $table->timestamps();

            $table->unique(['firm_id', 'user_id']);
        });

        // A Gmail conversation. Kept after a disconnect if it was filed on a matter:
        // by then it's part of the case file.
        Schema::create('email_threads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firm_id')->constrained()->restrictOnDelete();
            // Whose mailbox it came from. Until a thread is filed, only this person sees it.
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('gmail_account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('mailbox', 255); // the Google address, kept after a disconnect
            $table->string('gmail_thread_id', 64); // Google's id for the conversation
            $table->string('subject', 500);
            $table->timestampTz('last_message_at');
            $table->timestamps();

            $table->unique(['firm_id', 'mailbox', 'gmail_thread_id']);
        });

        Schema::create('email_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firm_id')->constrained()->restrictOnDelete();
            $table->foreignId('email_thread_id')->constrained()->cascadeOnDelete();
            $table->string('gmail_message_id', 64);
            $table->string('from_name', 255)->nullable();
            $table->string('from_email', 255);
            $table->jsonb('to'); // [{name, email}, …]
            $table->jsonb('cc');
            $table->string('subject', 500);
            $table->timestampTz('sent_at');
            $table->string('snippet', 500); // Google's one-line preview
            // Plain text only. If an email only has HTML, we keep its text with the
            // tags stripped: showing someone else's HTML in our app could run their code.
            $table->text('body_text');
            $table->jsonb('attachments'); // [{attachment_id, filename, mime_type, size}] — names only, not the files
            $table->timestamps();

            $table->unique(['email_thread_id', 'gmail_message_id']);
        });

        // Which thread is on which matter. One conversation can belong to two matters
        // (Elena's guardianship and her estate plan), so this is its own table.
        Schema::create('email_filings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firm_id')->constrained()->restrictOnDelete();
            $table->foreignId('matter_id')->constrained()->restrictOnDelete();
            $table->foreignId('email_thread_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20); // suggested | filed | dismissed
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->timestamps();

            // Suggest a thread for a matter once. A "not related" answer sticks.
            $table->unique(['matter_id', 'email_thread_id']);
            $table->index(['matter_id', 'status']);
        });

        DB::statement("alter table email_filings add constraint email_filings_status_check check (status in ('suggested', 'filed', 'dismissed'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('email_filings');
        Schema::dropIfExists('email_messages');
        Schema::dropIfExists('email_threads');
        Schema::dropIfExists('gmail_accounts');
    }
};
