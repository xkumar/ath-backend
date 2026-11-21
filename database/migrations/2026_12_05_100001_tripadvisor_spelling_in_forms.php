<?php

use App\Models\Form;
use Illuminate\Database\Migrations\Migration;

/** "How did you find us?" lists Tripadvisor (not TripAdvisor) in every form that has the question. Answers already received are left as they were. */
return new class extends Migration
{
    private function rename(string $from, string $to): void
    {
        foreach (Form::all() as $form) {
            $fields = $form->fields ?? [];
            $changed = false;
            foreach ($fields as &$f) {
                foreach ($f['options'] ?? [] as $i => $o) {
                    if (is_array($o) && ($o['label'] ?? null) === $from) {
                        $f['options'][$i]['label'] = $to;
                        if (($o['value'] ?? null) === $from) {
                            $f['options'][$i]['value'] = $to;
                        }
                        $changed = true;
                    }
                }
            }
            unset($f);
            if ($changed) {
                $form->update(['fields' => $fields]);
            }
        }
    }

    public function up(): void
    {
        $this->rename('TripAdvisor', 'Tripadvisor');
    }

    public function down(): void
    {
        $this->rename('Tripadvisor', 'TripAdvisor');
    }
};
