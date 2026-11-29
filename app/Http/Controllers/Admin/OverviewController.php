<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\{User,StudentVerification,Report,MatchRecord,Message,ActivityLog,AuditLog};
use Illuminate\Support\Facades\DB;

class OverviewController extends Controller
{
    public function index()
    {
        $now=now();$week=$now->copy()->subDays(7);
        $growth=User::where('role','student')->where('created_at','>=',$week)->select(DB::raw('DATE(created_at) date'),DB::raw('COUNT(*) total'))->groupBy('date')->orderBy('date')->pluck('total','date');
        $daily=ActivityLog::where('created_at','>=',$week)->select(DB::raw('DATE(created_at) date'),DB::raw('COUNT(DISTINCT user_id) total'))->groupBy('date')->orderBy('date')->pluck('total','date');
        return view('admin.overview',[
            'stats'=>[
                'users'=>User::where('role','student')->count(),
                'active'=>User::where('role','student')->where('account_status','active')->count(),
                'pending'=>StudentVerification::where('status','pending')->count(),
                'reports'=>Report::whereIn('status',['open','under_review'])->count(),
                'matches'=>MatchRecord::count(),'messages'=>Message::count(),
            ],
            'verificationQueue'=>StudentVerification::with('user')->where('status','pending')->latest()->take(5)->get(),
            'recentReports'=>Report::with(['reporter','reportedUser'])->latest()->take(5)->get(),
            'recentActivities'=>ActivityLog::with('user')->latest()->take(8)->get(),
            'growth'=>$growth,'dailyActivity'=>$daily,
            'auditLogs'=>AuditLog::with('admin')->latest()->take(5)->get(),
        ]);
    }
}
