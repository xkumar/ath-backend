<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\TeamProfile;

class TeamController extends Controller
{
    public function index()
    {
        return response()->json(['data' => TeamProfile::active()->get()->map(fn ($t) => TeamProfile::card($t))->values()]);
    }

    public function show(string $slug)
    {
        $t = TeamProfile::active()->where('slug', $slug)->firstOrFail();

        return response()->json(['data' => TeamProfile::full($t)]);
    }
}
