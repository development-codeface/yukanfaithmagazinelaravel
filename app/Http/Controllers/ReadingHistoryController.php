<?php
namespace App\Http\Controllers;
use App\Services\ReadingHistoryService;
use Illuminate\Http\Request;
class ReadingHistoryController extends Controller
{
    public function index(Request $request, ReadingHistoryService $history)
    {
        return response()->json($history->forUser($request->user()));
    }
}
