<?php

use App\Models\Activity;
use App\Models\Destination;
use Illuminate\Database\Migrations\Migration;

/** The landing page text of Nepal and Tibet (Bhutan was filled in with the page itself). Only fills a destination whose text is still empty. */
return new class extends Migration
{
    public function up(): void
    {
        $nepal = [
            'intro' => 'Home to eight of the world\'s fourteen highest peaks, with teahouse treks, ancient cities and a warm welcome in every valley.',
            'body' => "Nepal packs the Himalaya, the jungle and the Kathmandu Valley into one small country. Trekkers come for Everest Base Camp, the Annapurna Circuit and the Manaslu Circuit; others come for the temples of Kathmandu, Bhaktapur and Patan, Pokhara's lakes, or a safari in Chitwan.\n\n"
                ."Most treks use family-run teahouses, so you walk light, sleep in a bed every night and eat local food along the way. Routes range from a gentle three-day walk to high-altitude expeditions and peak climbs.\n\n"
                .'Ace the Himalaya has organised trips in Nepal since 2006. Our licensed guides and porters are local, and our own team handles permits, flights, hotels and transfers, so the details are taken care of before you land.',
            'guide_intro' => 'What to know before you go: visas, permits, seasons, altitude and getting around.',
            'guide' => [
                ['icon' => 'about-doc', 'title' => 'Visa and entry requirements', 'text' => 'Most nationalities can get a tourist visa on arrival at Kathmandu airport or at a land border, or apply online beforehand. You need a passport valid for at least six months and a passport photo. Check the current fees and rules for your nationality before you travel.'],
                ['icon' => 'about-card', 'title' => 'Trekking permits and park fees', 'text' => 'Most treks need a national park or conservation area permit, and some regions need a special restricted-area permit with a licensed guide. We arrange every permit for you as part of your booking.'],
                ['icon' => 'trip-season', 'title' => 'Best time to visit', 'text' => 'Spring (March to May) and autumn (late September to November) have the clearest views and the most settled weather. Winter is cold at altitude but bright, and the summer monsoon suits rain-shadow regions such as Upper Mustang and Dolpo.'],
                ['icon' => 'trip-altitude', 'title' => 'Altitude and fitness', 'text' => 'Good general fitness is enough for most treks, but altitude affects everyone. Our itineraries include rest days for acclimatisation, and your guide watches for the signs of altitude sickness and decides when to slow down or descend.'],
                ['icon' => 'trip-accommodation', 'title' => 'Accommodation', 'text' => 'In cities we use handpicked hotels. On treks you stay in simple teahouses with twin rooms and shared bathrooms, or in tents on camping treks. Rooms get more basic and colder with height, so a warm sleeping bag helps.'],
                ['icon' => 'trip-meals', 'title' => 'Food and drink', 'text' => 'Dal bhat, rice with lentils and vegetables, is the staple and comes with refills. Teahouse menus also offer noodles, momos, soup, eggs and pizza. Drink boiled or treated water, and we can advise on purification and refills.'],
                ['icon' => 'why-card', 'title' => 'Money and tipping', 'text' => 'The currency is the Nepali rupee (NPR). Cards work in Kathmandu and Pokhara, but carry cash on the trail, where there are few ATMs. A tip for your guide and porters at the end of a trek is customary.'],
                ['icon' => 'activity-car', 'title' => 'Getting around', 'text' => 'Short flights link Kathmandu with Lukla, Pokhara and other trailheads, and weather can delay them, so we keep spare days in plans where it matters. Overland we use private vehicles with experienced drivers.'],
                ['icon' => 'about-shield', 'title' => 'Health, safety and insurance', 'text' => 'Travel insurance that covers trekking to your maximum altitude and helicopter evacuation is required. See your doctor about vaccinations and carry a small personal first aid kit. Our guides carry a first aid kit and are trained in wilderness first aid.'],
                ['icon' => 'ui-phone', 'title' => 'Communication and internet', 'text' => 'A local SIM card is easy to buy in Kathmandu with your passport. Many teahouses sell wifi or charging for a small fee, and mobile coverage fades on higher sections of the trails.'],
                ['icon' => 'about-leaf', 'title' => 'Travelling responsibly', 'text' => 'We keep groups small, use local guides, porters and suppliers, carry out our waste and look after porters with fair pay, insurance and proper clothing. Please bring a reusable bottle and say no to single-use plastic.'],
            ],
            'faqs' => [
                ['question' => 'When is the best time to trek in Nepal?', 'answer' => 'March to May and late September to November are the most popular and reliable seasons. Each has its own appeal: spring has rhododendrons in bloom, and autumn has the clearest skies.'],
                ['question' => 'How fit do I need to be?', 'answer' => 'For most treks you need to be able to walk five to seven hours a day for several days in a row. Regular walking, hiking or cardio training for a few months beforehand makes a real difference.'],
                ['question' => 'Do I need a guide for trekking in Nepal?', 'answer' => 'Many regions now require trekkers to go with a licensed guide, and we recommend one everywhere for safety and local knowledge. A guide is included in every Ace the Himalaya trek.'],
                ['question' => 'Is it safe to trek in Nepal?', 'answer' => 'Yes, when you go with an experienced operator, take acclimatisation days seriously and have proper insurance. Altitude and weather are the main risks, and your guide manages both.'],
                ['question' => 'How far ahead should I book?', 'answer' => 'Three to six months ahead is a good rule for spring and autumn, when flights and teahouses fill up. Last-minute trips are sometimes possible, so ask us.'],
                ['question' => 'What should I pack?', 'answer' => 'Layers, a good pair of broken-in boots, a warm sleeping bag, a rain jacket, sun protection and a reusable water bottle. Our packing list for each trip gives the full details.'],
                ['question' => 'Can I leave luggage in Kathmandu during my trek?', 'answer' => 'Yes. Most hotels store luggage you do not need on the trail, and we usually arrange this for you at no charge.'],
                ['question' => 'Can the itinerary be changed?', 'answer' => 'Yes. Every trip can be made private and adjusted for dates, pace, hotels and interests.'],
            ],
            'acts' => [
                'trekking-in-nepal' => 'Teahouse and camping treks from Everest Base Camp to the Annapurna and Manaslu circuits.',
                'climbing-and-expedition-in-nepal' => 'Trekking peaks and high expeditions with experienced climbing guides and Sherpa support.',
                'cultural-tour-sightseeing-in-nepal' => 'Temples, stupas and old royal cities of the Kathmandu Valley, Pokhara and Lumbini.',
                'mountain-biking-in-nepal' => 'Trails and mountain roads through villages, forest and high valleys.',
                'luxury-treks-in-nepal' => 'Lodges with private rooms and extra comfort on classic trekking routes.',
                'luxury-tours-in-nepal' => 'Fine hotels, private transport and unhurried sightseeing across Nepal.',
                'day-trips-in-nepal' => 'Short trips from Kathmandu and Pokhara when you have a day to spare.',
                'voluntourism-in-nepal' => 'Give some of your time to local schools and communities during your trip.',
                'extend-your-trip-in-nepal' => 'Add days to your trek or tour: safaris, lakes, temples and hill stations.',
                'other-activities-in-nepal' => 'Rafting, paragliding, jungle safaris and other ways to spend your days.',
            ],
        ];

        $tibet = [
            'intro' => 'The roof of the world: monasteries, the Potala Palace, turquoise lakes and the north face of Everest.',
            'body' => "Tibet sits on a high plateau north of the Himalaya, where the average height is above 4,000 metres. Lhasa is the cultural centre, with the Potala Palace, the Jokhang Temple and the monasteries of Drepung and Sera. Beyond it lie Shigatse, Gyantse, the Yamdrok Lake and the road to Everest Base Camp on the Tibetan side.\n\n"
                ."Travel in Tibet is arranged through a licensed agency: you need a Tibet Travel Permit, and foreign visitors travel with a guide and a driver. That is where a local operator matters most, because the permits have to be in order before you can board a flight or cross the border.\n\n"
                .'Ace the Himalaya arranges your permits and visas, and we plan tours from Kathmandu or from mainland China with careful acclimatisation built in. Many guests combine Tibet with Nepal or Bhutan on one trip.',
            'guide_intro' => 'What to know before you go: permits, altitude, seasons, culture and getting around.',
            'guide' => [
                ['icon' => 'about-doc', 'title' => 'Permits and entry requirements', 'text' => 'Every visitor needs a Tibet Travel Permit, issued only through a licensed agency, and a Chinese visa or group visa. We apply for them once your booking is confirmed. Permits need your passport details well in advance, so book early.'],
                ['icon' => 'about-card', 'title' => 'Tour costs and what is included', 'text' => 'Prices cover permits, a guide, a driver, a private vehicle, entrance fees and hotels. International flights and personal expenses are extra, and the exact inclusions are listed on each trip.'],
                ['icon' => 'trip-season', 'title' => 'Best time to visit', 'text' => 'April to October is the main season. May and September to October bring the clearest weather, and the plateau is greenest in summer. Winter is cold and quiet, and some roads and sites are less accessible.'],
                ['icon' => 'trip-altitude', 'title' => 'Altitude and acclimatisation', 'text' => 'Lhasa is at about 3,650 m and some passes are above 5,000 m. We plan slow ascents with time in Lhasa first. Drink plenty of water, rest on the first day and tell your guide about headaches or breathlessness.'],
                ['icon' => 'about-heart', 'title' => 'Culture and etiquette', 'text' => 'Dress modestly at monasteries, walk clockwise around holy sites, and ask before photographing people or inside temples. Do not touch prayer flags or religious objects, and avoid talking about politics.'],
                ['icon' => 'trip-meals', 'title' => 'Food and accommodation', 'text' => 'Tibetan food includes tsampa, momos, yak butter tea and noodle soups, with Chinese and western dishes in towns. We use comfortable hotels in cities and simple guesthouses in remote areas, where heating and hot water can be limited.'],
                ['icon' => 'why-card', 'title' => 'Currency and payments', 'text' => 'The currency is the Chinese yuan (CNY). Cards work in some larger hotels, but mobile payments are common and foreign cards are not always accepted, so carry some cash.'],
                ['icon' => 'activity-car', 'title' => 'Transportation and getting around', 'text' => 'You travel by private vehicle with your driver. You can reach Lhasa by air from Kathmandu or from several cities in China, and Chinese rail lines now reach Lhasa as well. Roads are good on main routes but distances are long.'],
                ['icon' => 'about-shield', 'title' => 'Health, safety and insurance', 'text' => 'Tibet is safe for visitors. Take out travel insurance that covers high altitude and medical evacuation, and see your doctor before you go, especially if you have heart or lung conditions.'],
                ['icon' => 'ui-phone', 'title' => 'Internet and communication', 'text' => 'Hotels have wifi, but many western websites and apps are restricted in China, so install a VPN before you arrive if you want access to them. Mobile coverage is good along main roads and weaker in remote areas.'],
            ],
            'faqs' => [
                ['question' => 'Do I need a permit to visit Tibet?', 'answer' => 'Yes. All foreign visitors need a Tibet Travel Permit, which we obtain for you, and you must travel with a guide and a driver. You cannot get the permit without booking a tour.'],
                ['question' => 'How long before my trip should I book?', 'answer' => 'Book at least two to three months ahead. The permit and visa process takes time, and the spring and autumn seasons fill up first.'],
                ['question' => 'Can I travel to Tibet from Nepal?', 'answer' => 'Yes. Many of our tours start from Kathmandu, either by flight to Lhasa or overland through the Kerung or Kodari border crossings, depending on what is open at the time.'],
                ['question' => 'How do I deal with the altitude?', 'answer' => 'Allow time to acclimatise: we plan a slow start in Lhasa, drink plenty of water, avoid alcohol on arrival and keep a gentle pace. Our guides know the signs of altitude sickness and the route down.'],
                ['question' => 'Is there a minimum group size?', 'answer' => 'Tibet tours can run for one traveller or more, since everyone has a private guide and vehicle. Group departures are also available on selected dates.'],
                ['question' => 'Can I visit Everest Base Camp in Tibet?', 'answer' => 'Yes. The Tibetan side has a road to the base camp, with views of the north face. A separate permit is needed, and we include it in the tours that go there.'],
                ['question' => 'Is Tibet suitable for older travellers or families?', 'answer' => 'Yes, with care. Slower itineraries with extra days in Lhasa suit most people in good health. Talk to your doctor about the altitude before booking.'],
                ['question' => 'Can the itinerary be changed?', 'answer' => 'Within what the permit allows, yes. Dates, hotels and the order of places can be adjusted, and we can combine Tibet with Nepal or Bhutan.'],
            ],
            'acts' => [
                'trekking-in-tibet' => 'Walks to Everest Base Camp on the north side and around Mount Kailash and Lake Manasarovar.',
                'climbing-and-expedition-in-tibet' => 'Expeditions to high peaks of the plateau with experienced guides and full support.',
                'cultural-tour-and-sightseeing-in-tibet' => 'Lhasa, Shigatse and Gyantse: palaces, monasteries and the old towns of the plateau.',
                'cycling-and-mountain-biking-in-tibet' => 'Long rides across high passes and wide plateau roads.',
            ],
        ];

        foreach (['nepal' => $nepal, 'tibet' => $tibet] as $slug => $c) {
            $d = Destination::where('slug', $slug)->first();
            if ($d && blank($d->intro) && blank($d->body)) {
                $d->update(['intro' => $c['intro'], 'body' => $c['body'], 'guide_intro' => $c['guide_intro'], 'guide' => $c['guide'], 'faqs' => $c['faqs']]);
            }
            foreach ($c['acts'] as $a => $text) {
                Activity::where('slug', $a)->whereNull('intro')->update(['intro' => $text]);
            }
        }
    }

    public function down(): void {}
};
