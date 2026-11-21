<?php

use App\Models\Destination;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The destination landing page (designed in docs/mockups/destination-bhutan.html): a short lead and a "read more" text next to the hero
 * picture, featured trips, one block of trips for each activity, reviews, a travel guide, FAQs and the blog. Bhutan is filled in as the first one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('destinations', function (Blueprint $t) {
            $t->text('body')->nullable()->after('intro');
            $t->json('featured_trip_ids')->nullable()->after('body');
            $t->text('guide_intro')->nullable()->after('featured_trip_ids');
            $t->json('guide')->nullable()->after('guide_intro');
            $t->json('faqs')->nullable()->after('guide');
        });

        $bhutan = Destination::where('slug', 'bhutan')->first();
        if ($bhutan) {
            $bhutan->update([
                'intro' => 'The last Himalayan kingdom: dzongs on hilltops, prayer flags on every pass and a country that measures success by happiness.',
                'body' => "Bhutan is a small kingdom between India and Tibet, with deep valleys, monasteries and a living Buddhist culture. Tours link the western valleys of Paro, Thimphu and Punakha, and reach east to Bumthang for those with more time.\n\n"
                    ."Gross National Happiness guides everything from tourism to the way forests are protected, and more than half of the country stays under tree cover. Visitors come for the Tiger's Nest Monastery above Paro, the dzongs of Punakha and Thimphu, and the masked dances of the tshechu festivals.\n\n"
                    .'Ace the Himalaya runs cultural tours, festival tours, treks and motorcycle trips across Bhutan, with licensed local guides and our own team handling visas, hotels and transport.',
                'guide_intro' => 'What to know before you go: visas, costs, seasons, culture and getting around.',
                'guide' => [
                    ['icon' => 'about-doc', 'title' => 'Visa, permits and entry requirements', 'text' => 'Most travellers need a visa and a booked tour. We apply for your visa through the Bhutan tourism system once your booking is confirmed, and your guide meets you on arrival at Paro. Your passport must be valid for at least six months.'],
                    ['icon' => 'about-card', 'title' => 'Tour costs and budget planning', 'text' => 'Prices include accommodation, meals, a licensed guide, a driver, transport and entry fees. The Sustainable Development Fee (SDF) is charged per person per night and is shown separately so you can see exactly where the money goes.'],
                    ['icon' => 'trip-season', 'title' => 'Best time to visit', 'text' => 'March to May and September to November bring the clearest skies and the main festivals. Winters are cold but bright and quiet; the summer monsoon is green and wet, with fewer visitors.'],
                    ['icon' => 'ui-calendar', 'title' => 'Festivals and timing', 'text' => 'Tshechus are held in each valley on dates set by the lunar calendar. Paro and Punakha are the best known. Popular festival dates sell out months ahead, so book early.'],
                    ['icon' => 'about-heart', 'title' => 'Cultural etiquette', 'text' => 'Dress modestly at dzongs and temples, remove shoes and hats before going in, walk clockwise around chortens and prayer wheels, and ask before photographing people. Photos inside temples are not allowed.'],
                    ['icon' => 'trip-meals', 'title' => 'Food and accommodation', 'text' => 'Meals are rice, vegetables and chilli with cheese (ema datshi), with western options in hotels. We use handpicked 3 to 5 star hotels, farmhouses and camps on treks.'],
                    ['icon' => 'why-card', 'title' => 'Currency, payments and tipping', 'text' => 'The currency is the ngultrum (BTN), equal in value to the Indian rupee. Cards work in larger hotels; carry cash in villages. A tip for your guide and driver at the end of the trip is customary.'],
                    ['icon' => 'activity-car', 'title' => 'Transportation and getting around', 'text' => 'Roads are winding and slow, so distances take longer than they look. You travel by private vehicle with your driver. Flights arrive at Paro from Kathmandu, Delhi, Bangkok and a few other cities.'],
                    ['icon' => 'about-shield', 'title' => 'Health, safety and travel insurance', 'text' => 'Bhutan is very safe. Carry any personal medication and take out travel insurance that covers medical care and evacuation, plus altitude if you plan to trek.'],
                    ['icon' => 'ui-phone', 'title' => 'Communication, SIM cards and internet', 'text' => 'Hotels have wifi. A local SIM card is easy to buy at Paro airport or in Thimphu with your passport, and mobile data works in towns and along most roads.'],
                    ['icon' => 'about-tag', 'title' => 'Shopping tips', 'text' => 'Look for hand-woven textiles, thangka paintings, masks, wooden bowls and incense. Buy from craft shops and ask for a receipt for items you carry out.'],
                ],
                'faqs' => [
                    ['question' => 'How much does a Bhutan trip cost?', 'answer' => 'Tours start from about USD 1,560 for 5 days. The total depends on length, season, hotel level and group size. The Sustainable Development Fee is shown separately.'],
                    ['question' => 'Do I need a guide in Bhutan?', 'answer' => 'Yes. Visitors from most countries travel with a licensed guide and driver. They are included in every Ace the Himalaya tour.'],
                    ['question' => 'How far ahead should I book?', 'answer' => 'Book at least 3 to 4 months ahead, and 6 months or more for the Paro and Punakha festivals in spring and autumn.'],
                    ['question' => 'How many days do I need?', 'answer' => 'Five days covers Paro, Thimphu and Punakha. Seven to ten days adds Bumthang or a trek. Two weeks lets you see both east and west.'],
                    ['question' => 'How do I get to Bhutan?', 'answer' => 'You fly into Paro on Drukair or Bhutan Airlines, usually from Kathmandu, Delhi, Bangkok or Singapore. Many guests combine Bhutan with Nepal.'],
                    ['question' => 'Is Bhutan good for families?', 'answer' => 'Yes. Our cultural tours suit children and older travellers, and we plan short driving days and easy walks.'],
                    ['question' => "Is the Tiger's Nest hike hard?", 'answer' => 'It is a steady 5 to 6 hour round trip climb to about 3,120 m. Most people with average fitness manage it, and ponies are available for part of the way.'],
                    ['question' => 'Can the itinerary be changed?', 'answer' => 'Yes. Every tour can be made private and adjusted for dates, pace, hotels and interests.'],
                ],
            ]);
        }

        // a one-line description for each Bhutan activity, shown under its heading
        foreach ([
            'trekking-in-bhutan' => 'Remote trails through rhododendron forest and high passes, with Himalayan views.',
            'cultural-tour-and-sightseeing-in-bhutan' => 'Dzongs, monasteries and village life in Paro, Thimphu, Punakha and Bumthang.',
            'festival-tours-in-bhutan' => 'Time your visit with a tshechu: masked dances, giant thangka unveilings and a country in its best clothes.',
            'cycling-and-mountain-biking-in-bhutan' => 'Quiet mountain roads and long descents through valleys, villages and forest.',
            'motorcycling-in-bhutan' => 'Ride Royal Enfields along the old east-west highway.',
        ] as $slug => $text) {
            \App\Models\Activity::where('slug', $slug)->whereNull('intro')->update(['intro' => $text]);
        }
    }

    public function down(): void
    {
        Schema::table('destinations', fn (Blueprint $t) => $t->dropColumn(['body', 'featured_trip_ids', 'guide_intro', 'guide', 'faqs']));
    }
};
