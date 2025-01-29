<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class CustomerController extends Controller
{
    // This method retrieves customers with validation.
    public function index(Request $request){
        // Validate incoming parameters.
        $validator = Validator::make($request->all(), [
            'time' => 'date',
            'id' => 'integer|numeric'
        ]);

        // Return validation errors if validation fails.
        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->errors()
            ], 422);
        }

        // Build query to fetch customers from the 'customers' table.
        $query = DB::connection('doit')->table('customers');

        // Add filters based on the request parameters.
        if ($request->id) {
            $query->where('id', $request->id);
        } elseif ($request->time) {
            $query->where('updated_at', '>', $request->time);
        }

        // Execute query and fetch customers.
        $customers = $query->get();

        // Log the generated SQL query.
        Log::debug('Query: ' . $query->toSql());

        // Return customers as JSON response.
        return response()->json($customers);
    }
}
