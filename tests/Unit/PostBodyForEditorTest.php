<?php

namespace Tests\Unit;

use App\Support\PostBody;
use PHPUnit\Framework\TestCase;

/** A picture and its caption saved loose between paragraphs cannot be edited; the editor gets them in a paragraph. */
class PostBodyForEditorTest extends TestCase
{
    public function test_a_loose_picture_and_caption_go_in_a_paragraph(): void
    {
        $out = PostBody::forEditor('<p>One</p><img src="/storage/a.jpg" alt="A" width="1200" height="900">Trekker at camp<p>Two</p>');

        $this->assertSame('<p>One</p><p><img src="/storage/a.jpg" alt="A" width="1200" height="900">Trekker at camp</p><p>Two</p>', $out);
    }

    public function test_a_caption_with_a_link_or_bold_stays_with_its_picture_and_two_pictures_stay_apart(): void
    {
        $out = PostBody::forEditor('<img src="/a.jpg">Photo by <a href="/x/">Sujan</a> and <strong>team</strong><img src="/b.jpg">Second<h2>Next</h2>');

        $this->assertSame('<p><img src="/a.jpg">Photo by <a href="/x/">Sujan</a> and <strong>team</strong></p><p><img src="/b.jpg">Second</p><h2>Next</h2>', $out);
    }

    public function test_text_that_is_already_in_paragraphs_is_left_alone(): void
    {
        $html = '<p>One</p><p><img src="/a.jpg">Caption</p><h2>Head</h2><ul><li>x</li></ul>';
        $this->assertSame($html, PostBody::forEditor($html));
        $this->assertSame('<p>No pictures</p>', PostBody::forEditor('<p>No pictures</p>'));
        $this->assertNull(PostBody::forEditor(null));
        $this->assertSame('', PostBody::forEditor(''));
    }

    public function test_accents_and_dashes_are_kept(): void
    {
        $this->assertSame('<p><img src="/a.jpg">Café – Kathmandu’s Thamel</p>', PostBody::forEditor('<img src="/a.jpg">Café – Kathmandu’s Thamel'));
    }

    public function test_a_picture_alone_on_its_line_is_wrapped(): void
    {
        $this->assertSame('<p>A</p><p><img src="/a.jpg"></p><p>B</p>', PostBody::forEditor('<p>A</p><img src="/a.jpg"><p>B</p>'));
    }
}
