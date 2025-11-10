<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Movie;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

class MovieController extends Controller
{
    public function index(Request $request)
    {
        try {
            $status = $request->query('status'); // playing_now, upcoming, archived

            $query = Movie::query();

            if ($status) {
                $query->where('status', $status);
            } else {
                // Default: tampilkan playing_now dan upcoming saja (exclude archived)
                $query->whereIn('status', ['playing_now', 'upcoming']); // ✅ FIXED!
            }

            $movies = $query->orderBy('release_date', 'desc')->get();

            return response()->json([
                'status' => 'success',
                'data' => $movies
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch movies:', ['error' => $e->getMessage()]);

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to fetch movies: ' . $e->getMessage()
            ], 500);
        }
    }

    public function show($id)
    {
        try {
            // FIXED: Remove 'schedules.price' karena price sudah ada di schedules
            $movie = Movie::with(['schedules.studio'])->findOrFail($id);

            return response()->json([
                'status' => 'success',
                'data' => $movie
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch movie detail:', ['error' => $e->getMessage()]);

            return response()->json([
                'status' => 'error',
                'message' => 'Movie not found'
            ], 404);
        }
    }

    public function playingNow()
    {
        try {
            $movies = Movie::where('status', 'playing_now')
                ->orderBy('title')
                ->get();

            return response()->json([
                'status' => 'success',
                'data' => $movies
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch playing now movies:', ['error' => $e->getMessage()]);

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to fetch movies: ' . $e->getMessage()
            ], 500);
        }
    }

    public function comingSoon()
    {
        try {
            // ✅ FIXED: 'upcoming' bukan 'coming_soon'
            $movies = Movie::where('status', 'upcoming')
                ->orderBy('release_date')
                ->get();

            return response()->json([
                'status' => 'success',
                'data' => $movies
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch coming soon movies:', ['error' => $e->getMessage()]);

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to fetch movies: ' . $e->getMessage()
            ], 500);
        }
    }

    public function archived()
    {
        try {
            $movies = Movie::where('status', 'archived')
                ->orderBy('release_date', 'desc')
                ->get();

            return response()->json([
                'status' => 'success',
                'data' => $movies
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch archived movies:', ['error' => $e->getMessage()]);

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to fetch movies: ' . $e->getMessage()
            ], 500);
        }
    }

    public function autoArchive()
{
    try {
        \Artisan::call('movies:auto-archive');
        $output = \Artisan::output();

        return response()->json([
            'status' => 'success',
            'message' => 'Auto-archive process completed',
            'output' => $output
        ]);
    } catch (\Exception $e) {
        Log::error('Manual auto-archive failed:', ['error' => $e->getMessage()]);

        return response()->json([
            'status' => 'error',
            'message' => 'Auto-archive failed: ' . $e->getMessage()
        ], 500);
    }
}
}
