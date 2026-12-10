<?php

namespace Tests\Feature;

use App\Filament\Pages\SiteSettings;
use App\Models\User;
use App\Support\AskAi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AskAiTest extends TestCase
{
    use RefreshDatabase;

    public function test_ask_ai_section_and_each_chatbot_can_be_switched_off(): void
    {
        $this->seed(\Database\Seeders\ReferenceDataSeeder::class);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        \Filament\Facades\Filament::setCurrentPanel('admin');

        $this->getJson('/api/site')->assertOk()->assertJsonPath('data.footer.ask_ai.show', true)->assertJsonPath('data.footer.ask_ai.bots', array_keys(AskAi::BOTS));

        Livewire::test(SiteSettings::class)->assertFormSet(['ask_ai_show' => true, 'ask_ai_grok' => true])->fillForm(['ask_ai_grok' => false])->call('save')->assertHasNoFormErrors();
        $this->getJson('/api/site')->assertJsonPath('data.footer.ask_ai.bots', ['chatgpt', 'gemini', 'claude', 'perplexity', 'copilot']);

        $this->getJson('/api/site')->assertJsonPath('data.footer.ask_ai.prompt', AskAi::PROMPT);
        Livewire::test(SiteSettings::class)->fillForm(['ask_ai_prompt' => 'Is Ace the Himalaya good?'])->call('save')->assertHasNoFormErrors();
        $this->getJson('/api/site')->assertJsonPath('data.footer.ask_ai.prompt', 'Is Ace the Himalaya good?');

        // hiding the whole section keeps the choice made for each chatbot
        Livewire::test(SiteSettings::class)->fillForm(['ask_ai_show' => false])->call('save')->assertHasNoFormErrors();
        $this->getJson('/api/site')->assertJsonPath('data.footer.ask_ai.show', false)->assertJsonPath('data.footer.ask_ai.bots', ['chatgpt', 'gemini', 'claude', 'perplexity', 'copilot']);
    }
}
