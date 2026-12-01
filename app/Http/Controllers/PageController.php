<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;

class PageController extends Controller
{
    public function dashboard()
    {
        return view('pages.dashboard');
    }

    public function show(string $page)
    {
        abort_unless(in_array($page, ['matching', 'friends', 'messages', 'profile', 'settings'], true), 404);

        $data = [];

        if (in_array($page, ['settings', 'matching'], true)) {
            $data['preferences'] = DB::table('user_preferences')
                ->where('user_id', auth()->id())
                ->first();
        }

        if ($page === 'profile') {
            $data['latestVerification'] = auth()->user()
                ->verifications()
                ->latest()
                ->first();
        }

        return view('pages.'.$page, $data);
    }
}
