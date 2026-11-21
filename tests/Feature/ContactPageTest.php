<?php

namespace Tests\Feature;

use App\Models\Form;
use App\Models\Page;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ContactPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_contact_page_has_its_template_texts_and_questions(): void
    {
        $d = $this->getJson('/api/pages/contact-us')->assertOk()->assertJsonPath('data.template', 'contact')->json('data');
        $this->assertSame('Talk to a local Himalayan expert', $d['content']['heading']);
        $this->assertSame('contact', $d['content']['form_slug']);
        $this->assertCount(4, $d['content']['faqs']);
        // nothing about phone numbers, address or experts is stored on the page: those come from Site settings
        $this->assertArrayNotHasKey('address', $d['content']);
        $this->assertArrayNotHasKey('experts', $d['content']);
    }

    public function test_contact_form_exists_with_the_site_inquiry_fields_and_emails(): void
    {
        $form = Form::where('slug', 'contact')->firstOrFail();
        $this->assertSame(['full_name', 'country', 'phone', 'email', 'how_found', 'message', 'page'], array_column($form->fields, 'name'));
        $this->assertSame(['admin', 'confirmation'], $form->notifications()->orderBy('sort')->pluck('type')->all());
        $this->getJson('/api/forms/contact')->assertOk()->assertJsonPath('data.slug', 'contact');
    }

    public function test_contact_page_form_renders_in_the_admin(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $page = Page::where('slug', 'contact-us')->firstOrFail();
        Livewire::test(\App\Filament\Resources\Pages\Pages\EditPage::class, ['record' => $page->id])->assertSuccessful()->assertSee('Ways to reach us')->assertSee('Message form')->assertSee('Site settings');
    }
}
