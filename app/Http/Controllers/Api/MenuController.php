<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Datlechin\FilamentMenuBuilder\Models\Menu;
use Datlechin\FilamentMenuBuilder\Support\MenuNode;
use Illuminate\Http\JsonResponse;

/** Menus by location, for the Next.js header and footer. */
class MenuController extends Controller
{
    private const LOCATIONS = ['header', 'footer-destinations', 'footer-activities', 'footer-company', 'footer-useful'];

    public function index(): JsonResponse
    {
        $out = [];
        foreach (self::LOCATIONS as $location) {
            $tree = Menu::location($location)?->tree();
            $out[$location] = $tree ? array_map(fn (MenuNode $n) => $this->node($n), $tree->nodes()) : [];
        }

        return response()->json(['data' => $out]);
    }

    /** @return array<string,mixed> */
    private function node(MenuNode $n): array
    {
        return [
            'type' => $n->type,
            'title' => $n->title,
            'days' => $n->data['days'] ?? $this->tripDays($n),
            'url' => $n->url,
            'new_tab' => $n->target === '_blank',
            'children' => array_map(fn (MenuNode $c) => $this->node($c), array_values($n->children)),
        ];
    }

    /** Trip items show their own duration, so it never goes out of date. */
    private function tripDays(MenuNode $n): ?string
    {
        if ($n->type !== 'model') {
            return null;
        }
        $item = \Datlechin\FilamentMenuBuilder\Models\MenuItem::with('linkable')->find($n->id);

        return $item?->linkable instanceof \App\Models\Trip ? $item->linkable->duration_days.($item->linkable->duration_days === 1 ? ' Day' : ' Days') : null;
    }
}
