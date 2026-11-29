<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SettingsController extends Controller
{
    public function update(Request $request)
    {
        DB::table('user_preferences')->updateOrInsert(
            ['user_id'=>$request->user()->id],
            [
                'show_name_in_match'=>$request->boolean('show_name_in_match'),
                'show_nim_in_match'=>$request->boolean('show_nim_in_match'),
                'allow_friend_requests'=>$request->boolean('allow_friend_requests'),
                'message_notifications'=>$request->boolean('message_notifications'),
                'updated_at'=>now(),
                'created_at'=>now(),
            ]
        );
        return back()->with('success','Pengaturan berhasil diperbarui.');
    }
}
