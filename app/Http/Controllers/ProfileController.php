<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
class ProfileController extends Controller
{
    public function update(Request $request)
    {
        $data=$request->validate([
            'name'=>'required|string|max:100',
            'faculty'=>'nullable|string|max:120',
            'study_program'=>'nullable|string|max:120',
            'entry_year'=>'nullable|integer|min:2000|max:2100',
            'bio'=>'nullable|string|max:500',
        ]);
        $request->user()->update($data);
        return back()->with('success','Profil berhasil diperbarui.');
    }
}
