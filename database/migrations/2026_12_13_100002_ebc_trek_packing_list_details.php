<?php

use App\Models\Trip;
use App\Support\PackingSync;
use Illuminate\Database\Migrations\Migration;

/** The updated packing list of the Everest Base Camp Trek: every item with its quantity and a one-line description. The old list is kept by ContentBackup. */
return new class extends Migration {
    /** category => lines of "item | quantity | description" */
    private function list(): array
    {
        return [
            'General' => [
                'Sleeping bag | 1 pc | Warm sleeping bag for cold nights. Rated to -20°C (-4°F), with Gore DryLoft breathable fabric, durable nylon ripstop shell, silky taffeta lining and 900-fill power 100% goose down insulation. Available for rent at USD 35.',
                'Sleeping bag liner | 1 pc | Thin liner that adds warmth and keeps the sleeping bag clean.',
                'Down jacket | 1 pc | Warm jacket for cold, windy high-altitude days. Rated to -15°C (5°F), with 100% goose down, durable ripstop nylon shell, wind-resistant layer, adjustable hood, elastic cuffs and zip pockets. Available for rent at USD 35.',
                'Day pack | 1 pc | Small backpack for carrying water, snacks, layers and camera on daily treks.',
                'Duffel bag | 1 pc | Large, durable bag that porters carry for your main gear. We provide a duffel bag to each trekker.',
                'Water bottle | 1 pc | Leak-proof bottle to keep you hydrated throughout the day. Bring 1.5 to 2 ltrs.',
                'Trekking pole | 1 pair | Adjustable poles that reduce knee strain and improve balance on steep, rocky trails.',
                'Headlamp | 1 pc | Hands-free light for early starts, night walks and teahouse use.',
                'Dry bag | 1 pc | Waterproof sack for storing wet clothes, and keeping electronics and documents dry in rain or river crossings.',
                'Raincoat | 1 pc | Lightweight waterproof layer to protect you from rain and snow.',
                'Adapter | 1 pc | Plug adapter for charging devices in Nepal, which uses Type C and Type D sockets (230V).',
                'Passport | 1 pc | Valid passport for entry, permits and checkpoints. Keep a copy handy.',
            ],
            'Head' => [
                'Sunhat or cap | 1 pc | Shields your face and neck from strong high-altitude UV. We provide a cap to each trekker.',
                'Knitted hat or beanie | 1 pc | Keeps your head warm on cold mornings and evenings.',
                'Scarf or neck buff | 1 pc | Multi-use neck gaiter for covering neck, face and head against sun, dust and wind. We provide a neck buff to each trekker.',
                'Sunglasses | 1 pc | UV-protective, ideally wraparound, to guard against snow glare.',
            ],
            'Upper Body' => [
                'Thermal base layer | 1 set | Close-fitting layer that wicks sweat. Lightweight for warm months, heavyweight for winter.',
                'Quick-drying T-shirts | 2 pcs | Lightweight tees that dry fast after daytime trekking.',
                'Long-sleeved trekking shirts | 2 pcs | Protect your arms from sun and cold while staying breathable.',
                'Fleece jacket or pullover | 1 pc | Warm mid-layer worn over base layers in cool weather.',
                'Waterproof and windproof jacket | 1 pc | Outer shell that blocks rain, snow and wind while remaining breathable.',
            ],
            'Lower Body' => [
                'Thermal base layer | 1 set | Warm, close-fitting layer worn under trousers. Lightweight or heavyweight by season.',
                'Hiking pants | 2 pcs | Durable, quick-drying trousers that allow free movement on trails.',
                'Comfortable pants for teahouses | 1 pc | Relaxed trousers for evenings in the guesthouses.',
                'Waterproof and windproof pants | 1 pc | Outer shell trousers for rain, snow and wind.',
                'Hiking shorts | 1 pc | Light shorts for the warmer, lower-altitude sections of the trek.',
            ],
            'Hands' => [
                'Lightweight gloves or liner gloves | 1 pair | Thin gloves for warmth, dust protection and use with trekking poles.',
                'Warm, wind and waterproof outer gloves | 1 pair | Insulated shell gloves that keep hands warm and dry in cold, wet or windy weather.',
            ],
            'Feet' => [
                'Waterproof hiking or trekking boots | 1 pair | Supportive, waterproof boots with good grip for rocky, muddy trails.',
                'Warm woolen or thermal socks | 2 pairs | Thick socks that keep feet warm during cold nights and high-altitude days.',
                'Regular hiking socks | 3 pairs | Cushioned, moisture-wicking socks for everyday walking.',
                'Thin liner socks (optional) | 2 pairs | Worn under hiking socks to reduce friction and blisters.',
                'Comfortable shoes or sneakers | 1 pair | Light footwear for walking around teahouses.',
                'Gaiters (optional) | 1 pair | Cover over boots that keep dust, mud or snow out.',
                'Ice cleats or microspikes | 1 pair | Attaches to your boots to grip icy and slippery trails. Recommended from November to March.',
            ],
            'Undergarments' => [
                'Quick-drying underwear | 5 pcs | Lightweight and fast-drying. Laundry is available at some stops.',
                'Sports bras (for women) | 2 pcs | Supportive, moisture-wicking bras for long days on the trail.',
                'Comfortable sleeping clothes or pajamas | 1 set | Loose, warm clothing for a restful night.',
            ],
            'First aid kits and medications' => [
                'Sunscreen | 1 bottle | High-SPF, broad-spectrum sunscreen for strong UV at altitude.',
                'Lip balm | 1 pc | With SPF, to prevent chapped, sunburnt lips in dry, windy conditions.',
                'Moisturizing cream or skin ointment | 1 tube | Keeps skin hydrated against cold, dry air.',
                'Personal medications | 1 set | Your own prescribed medicines in original packaging, with a spare supply.',
                'Basic personal first aid supplies | 1 kit | Plasters, blister care, pain relief and antiseptic for minor injuries.',
                'Toothbrush and toothpaste | 1 set | Daily oral hygiene on the trek.',
                'Toilet paper | 2 rolls | Essential, as it is not always available at teahouses.',
                'Soap, shampoo and other toiletries | 1 set | Travel-size items for washing on the trail.',
                'Quick-drying towel | 1 pc | Compact, lightweight towel that dries quickly after washing.',
            ],
            'Other Essentials' => [
                'Extra passport-sized photos | 4 pcs | Needed for trekking permits and some lodge or park registrations.',
                'Water purification tablets or UV purifier | 1 pack | Makes stream or tap water safe to drink if you treat it yourself.',
                'Hydration bladder | 1 pc | Reservoir in your day pack with a drinking tube for sipping on the move.',
                'Pillowcase | 1 pc | Lets you use your own pillow cover for comfort in teahouses.',
                'High-energy snacks | 1 pack | Protein bars, nuts or chocolate for quick energy on long climbs.',
                'Airline tickets | 2 copies | Keep copies, and leave one at our Kathmandu office in case your flight changes.',
                'Earplugs | 1 pair | Block noise in shared teahouse rooms and dormitories.',
            ],
            'Optional' => [
                'Power bank or spare batteries | 1 pc | Keeps phones and cameras charged where electricity is limited.',
                'Camera and mobile phone | 1 each | For capturing mountain scenery and staying in touch.',
                'Books, playing cards or travel games | 1 set | Entertainment for relaxing evenings in teahouses.',
                'Binoculars | 1 pc | Useful for spotting wildlife and distant peaks.',
                'Whistle | 1 pc | Safety signal for calling for help in an emergency.',
                'Thermos flask | 1 pc | Keeps hot drinks warm during cold mornings and long walks.',
            ],
        ];
    }

    public function up(): void
    {
        $trip = Trip::withoutGlobalScopes()->where('slug', 'everest-base-camp-trek')->first();
        if (! $trip) {
            return;
        }

        $aid = '<p>Our guides carry a first aid kit and essential medications during the trek. However, we recommend bringing your own personal supplies.</p>';
        $notes = $trip->packing_notes ?? [];

        $groups = [];
        foreach ($this->list() as $category => $lines) {
            $note = $notes[$category] ?? null;
            $isAid = $category === 'First aid kits and medications';
            $groups[] = [
                'category' => $category,
                'note_on' => $isAid ? true : (bool) ($note['on'] ?? false),
                'note' => $isAid ? $aid : (string) ($note['html'] ?? ''),
                'items' => array_map(function ($line) {
                    [$text, $qty, $desc] = array_map('trim', explode('|', $line, 3));

                    return ['text' => $text, 'quantity' => $qty, 'description' => $desc];
                }, $lines),
            ];
        }

        PackingSync::apply($trip, $groups);
    }

    public function down(): void
    {
    }
};
