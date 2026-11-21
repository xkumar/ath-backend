<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Gravity Forms-style builder: forms with editable fields, notifications, entries and an email log. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('forms', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('slug')->unique();
            $t->text('description')->nullable();
            $t->json('fields');                       // field definitions, see App\Forms\FieldTypes
            $t->json('settings')->nullable();         // submit label, success message, spam settings
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('form_notifications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('form_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('type', 20)->default('admin');   // admin | confirmation
            $t->string('to', 500);                      // addresses and merge tags, comma separated
            $t->string('reply_to', 255)->nullable();
            $t->string('subject');
            $t->longText('message');                    // HTML with merge tags
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::table('form_submissions', function (Blueprint $t) {
            $t->foreignId('form_id')->nullable()->after('id')->constrained('forms')->nullOnDelete();
            $t->json('fields')->nullable();             // label snapshot: renaming a field later never changes old entries
            $t->string('ip', 45)->nullable();
            $t->text('user_agent')->nullable();
            $t->string('source_url', 500)->nullable();
            $t->boolean('is_read')->default(false)->index();
            $t->boolean('is_spam')->default(false)->index();
            $t->string('spam_reason')->nullable();
        });

        Schema::create('email_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('form_submission_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('form_notification_id')->nullable()->constrained()->nullOnDelete();
            $t->string('to_email');
            $t->string('reply_to')->nullable();
            $t->string('subject');
            $t->longText('body_html');
            $t->string('status', 20)->default('queued')->index();   // queued | sent | failed
            $t->text('error')->nullable();
            $t->unsignedSmallInteger('attempts')->default(0);
            $t->string('mailer', 30)->nullable();
            $t->string('message_id')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamps();
            $t->index(['created_at']);
        });

        Schema::dropIfExists('email_templates');         // replaced by per-form notifications
    }

    public function down(): void
    {
        Schema::dropIfExists('email_logs');
        Schema::table('form_submissions', function (Blueprint $t) {
            $t->dropConstrainedForeignId('form_id');
            $t->dropColumn(['fields', 'ip', 'user_agent', 'source_url', 'is_read', 'is_spam', 'spam_reason']);
        });
        Schema::dropIfExists('form_notifications');
        Schema::dropIfExists('forms');
    }
};
