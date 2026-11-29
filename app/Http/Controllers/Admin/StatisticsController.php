<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\{User,MatchRecord,Message,ActivityLog};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StatisticsController extends Controller
{
    public function index(Request $request)
    {
        $period=$request->period==='30'?'30':($request->period==='7'?'7':'30');
        $since=now()->subDays((int)$period);
        $growth=User::where('role','student')->where('created_at','>=',$since)->select(DB::raw('DATE(created_at) date'),DB::raw('COUNT(*) total'))->groupBy('date')->orderBy('date')->pluck('total','date');
        $active=ActivityLog::where('created_at','>=',$since)->select(DB::raw('DATE(created_at) date'),DB::raw('COUNT(DISTINCT user_id) total'))->groupBy('date')->orderBy('date')->pluck('total','date');
        $matches=MatchRecord::where('created_at','>=',$since)->select(DB::raw('DATE(created_at) date'),DB::raw('COUNT(*) total'))->groupBy('date')->orderBy('date')->pluck('total','date');
        $messages=Message::where('created_at','>=',$since)->select(DB::raw('DATE(created_at) date'),DB::raw('COUNT(*) total'))->groupBy('date')->orderBy('date')->pluck('total','date');
        $stats=['registered'=>User::where('role','student')->count(),'daily'=>ActivityLog::whereDate('created_at',today())->distinct('user_id')->count('user_id'),'weekly'=>ActivityLog::where('created_at','>=',now()->subDays(7))->distinct('user_id')->count('user_id'),'monthly'=>ActivityLog::where('created_at','>=',now()->subDays(30))->distinct('user_id')->count('user_id'),'matches'=>MatchRecord::count(),'messages'=>Message::count(),'friend_requests'=>0];
        return view('admin.statistics.index',compact('period','growth','active','matches','messages','stats'));
    }
}
