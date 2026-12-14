<?php

namespace App\Support\PageTemplates;

/** Every page layout the site has. The key is saved on the page and is the name of the React template. */
class PageTemplates
{
    public const ALL = [
        'default' => DefaultTemplate::class,
        'video-reviews' => VideoReviewsTemplate::class,
        'offers' => OffersTemplate::class,
        'blog' => BlogTemplate::class,
        'about' => AboutTemplate::class,
        'contact' => ContactTemplate::class,
        'team' => TeamTemplate::class,
        'why-ace' => WhyTemplate::class,
        'fleets' => FleetsTemplate::class,
        'book-with-confidence' => BookWithConfidenceTemplate::class,
        'awards' => AwardsTemplate::class,
        'affiliations' => AffiliationsTemplate::class,
        'legal-documents' => LegalDocumentsTemplate::class,
        'policy' => PolicyTemplate::class,
        'responsible-travel' => ResponsibleTravelTemplate::class,
        'responsible-project' => ResponsibleProjectTemplate::class,
        'reviews' => ReviewsTemplate::class,
        'newsletter' => NewsletterTemplate::class,
        'find-trips' => FindTripsTemplate::class,
        'ad-landing' => AdLandingTemplate::class,
    ];

    public static function options(): array
    {
        return collect(self::ALL)->map(fn ($c) => $c::label())->all();
    }
}
