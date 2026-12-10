<?php

namespace App\Http\Controllers;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

abstract class RequestFormController extends Controller
{
    protected function formRecords(Request $request, string $table): Builder
    {
        $records = DB::table($table);

        if ($request->user()->hasRole('homeowner')) {
            $records->where('created_by', $request->user()->id);
        }

        return $records;
    }
}
