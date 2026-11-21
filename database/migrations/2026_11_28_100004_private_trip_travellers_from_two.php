<?php

use App\Models\Form;
use Illuminate\Database\Migrations\Migration;

/** The "No. of travellers" list of the private trip form starts at 2 (one traveller is not a group). A form that was edited in the admin is left alone only if it has no "1" option. */
return new class extends Migration
{
    public function up(): void
    {
        $form = Form::where('slug', 'private-trip')->first();
        if (! $form) {
            return;
        }
        $form->update(['fields' => collect($form->fields)->map(function ($f) {
            if (($f['name'] ?? '') === 'travellers' && isset($f['options'])) {
                $f['options'] = collect($f['options'])->reject(fn ($o) => ($o['value'] ?? null) === '1')->values()->all();
            }

            return $f;
        })->values()->all()]);
    }

    public function down(): void
    {
        $form = Form::where('slug', 'private-trip')->first();
        if (! $form) {
            return;
        }
        $form->update(['fields' => collect($form->fields)->map(function ($f) {
            if (($f['name'] ?? '') === 'travellers' && isset($f['options']) && ! collect($f['options'])->contains('value', '1')) {
                $f['options'] = array_merge([['label' => '1', 'value' => '1']], $f['options']);
            }

            return $f;
        })->values()->all()]);
    }
};
