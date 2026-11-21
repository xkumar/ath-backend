<?php

use App\Forms\DefaultMessages;
use App\Models\Form;
use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // the three numbers shown in the footer of the form emails
        Setting::firstOrCreate(['key' => 'email_team'], ['value' => [
            ['name' => 'Sujan (Mr.)', 'phone' => '+977 9851233710'],
            ['name' => 'Rupesh (Mr.)', 'phone' => '+977 9802364963'],
            ['name' => 'Prem (Mr.)', 'phone' => '+977 9851102225'],
        ]]);

        // new wording for the on-screen thank-you, the admin email and the traveller email of the three forms
        foreach (Form::whereIn('slug', ['trip-inquiry', 'contact', 'private-trip'])->get() as $form) {
            DefaultMessages::apply($form);
        }
    }

    public function down(): void
    {
        Setting::where('key', 'email_team')->delete();
    }
};
