<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('form_submissions', function (Blueprint $t) {
            $t->id();
            $t->string('type', 30)->index();                       // inquiry | private_booking | brochure | contact | partner
            $t->string('name')->nullable();
            $t->string('email')->nullable()->index();
            $t->string('phone', 40)->nullable();
            $t->string('country', 80)->nullable();
            $t->foreignId('trip_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('departure_id')->nullable()->constrained()->nullOnDelete();
            $t->json('payload')->nullable();                       // form-specific fields, no migration to change
            $t->string('status', 20)->default('new')->index();
            $t->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('subscribers', function (Blueprint $t) {
            $t->id();
            $t->string('email')->unique();
            $t->string('name')->nullable();
            $t->string('country', 80)->nullable();
            $t->string('source_page')->nullable();
            $t->string('mailchimp_id')->nullable();
            $t->string('status', 20)->default('pending');
            $t->json('tags')->nullable();
            $t->timestamps();
        });

        Schema::create('email_templates', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();
            $t->string('subject');
            $t->longText('body');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['email_templates', 'subscribers', 'form_submissions'] as $n) {
            Schema::dropIfExists($n);
        }
    }
};
