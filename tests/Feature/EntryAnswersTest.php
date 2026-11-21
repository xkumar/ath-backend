<?php

namespace Tests\Feature;

use App\Filament\Resources\FormSubmissions\Pages\ViewFormSubmission;
use App\Models\Form;
use App\Models\FormSubmission;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class EntryAnswersTest extends TestCase
{
    use RefreshDatabase;

    public function test_answers_show_as_label_over_value_blocks(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $form = Form::create(['name' => 'Contact', 'slug' => 'contact-test', 'fields' => []]);
        $entry = FormSubmission::create(['form_id' => $form->id, 'type' => $form->slug, 'payload' => [], 'fields' => [
            ['name' => 'full_name', 'type' => 'text', 'label' => 'Full Name', 'value' => 'Test Traveller', 'display' => 'Test Traveller'],
            ['name' => 'email', 'type' => 'email', 'label' => 'Email Address', 'value' => 'a@b.com', 'display' => 'a@b.com'],
            ['name' => 'message', 'type' => 'textarea', 'label' => 'Message', 'value' => 'Hello there', 'display' => 'Hello there'],
        ]]);

        Livewire::test(ViewFormSubmission::class, ['record' => $entry->getKey()])
            ->assertSuccessful()
            ->assertSee('Full Name')->assertSee('Test Traveller')
            ->assertSee('Email Address')->assertSee('a@b.com')
            ->assertSee('Hello there');
    }

    public function test_a_long_answer_keeps_its_line_breaks_without_a_gap_under_its_label(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $form = Form::create(['name' => 'Contact', 'slug' => 'contact-test', 'fields' => []]);
        $entry = FormSubmission::create(['form_id' => $form->id, 'type' => $form->slug, 'payload' => [], 'fields' => [
            ['name' => 'message', 'type' => 'textarea', 'label' => 'Message', 'value' => 'x', 'display' => "Line one <b>not bold</b>\nLine two"],
        ]]);

        $html = Livewire::test(ViewFormSubmission::class, ['record' => $entry->getKey()])->assertSuccessful()->html();
        $this->assertStringContainsString('Line one &lt;b&gt;not bold&lt;/b&gt;<br />', $html);   // escaped, and the break is a real <br>
        $this->assertStringNotContainsString('pre-line', $html);
    }
}
