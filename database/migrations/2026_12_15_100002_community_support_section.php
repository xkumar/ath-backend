<?php

use App\Models\HomepageSection;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    // the home page gets its "Community support" section, just before the blog (switch it off or move it in Website > Homepage Sections)
    public function up(): void
    {
        if (HomepageSection::where('type', 'community')->exists()) {
            return;
        }
        $at = HomepageSection::where('type', 'blog')->value('sort');
        if ($at !== null) {
            HomepageSection::where('sort', '>=', $at)->increment('sort');   // the later sections move down one place
        }
        HomepageSection::create(['type' => 'community', 'sort' => $at ?? ((int) HomepageSection::max('sort') + 1), 'is_active' => true, 'data' => require database_path('data/community_support.php')]);
    }

    public function down(): void
    {
        HomepageSection::where('type', 'community')->delete();
    }
};
