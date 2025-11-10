<?php

namespace App\Http\Controllers;

use App\Models\Movie;
use App\Models\User;
use App\Models\Schedule;
use App\Models\Studio;
use App\Models\Seat;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;

class AdminController extends Controller
{
    // ============= MOVIES =============
    public function getMovies()
    {
        try {
            $movies = Movie::orderBy('created_at', 'desc')->get();
            return response()->json(['status' => 'success', 'data' => $movies]);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    public function createMovie(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'title' => 'required|string|max:255',
                'duration' => 'required|integer',
                'genre' => 'required|string',
                'status' => 'required|in:upcoming,playing_now,archived'
            ]);

            if ($validator->fails()) {
                return response()->json(['status' => 'error', 'errors' => $validator->errors()], 422);
            }

            $movie = Movie::create($request->all());
            return response()->json(['status' => 'success', 'data' => $movie], 201);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    public function updateMovie(Request $request, $id)
    {
        try {
            $movie = Movie::findOrFail($id);
            $movie->update($request->all());
            return response()->json(['status' => 'success', 'data' => $movie]);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    public function deleteMovie($id)
    {
        try {
            $movie = Movie::findOrFail($id);
            $movie->delete();
            return response()->json(['status' => 'success', 'message' => 'Movie deleted successfully']);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    // ============= SCHEDULES =============
    public function getSchedules()
    {
        try {
            $schedules = Schedule::with(['movie', 'studio'])
                ->orderBy('date', 'desc')
                ->orderBy('showtime', 'asc')
                ->get();
            return response()->json(['status' => 'success', 'data' => $schedules]);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    public function createSchedule(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'movie_id' => 'required|exists:movies,id',
                'studio_id' => 'required|exists:studios,id',
                'date' => 'required|date',
                'showtime' => 'required',
                'price_weekday' => 'required|numeric|min:0',
                'price_weekend' => 'required|numeric|min:0'
            ]);

            if ($validator->fails()) {
                return response()->json(['status' => 'error', 'errors' => $validator->errors()], 422);
            }

            // Check conflict schedule
            $conflict = Schedule::where('studio_id', $request->studio_id)
                ->where('date', $request->date)
                ->where('showtime', $request->showtime)
                ->exists();

            if ($conflict) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Schedule conflict: Studio already booked at this time'
                ], 422);
            }

            $schedule = Schedule::create($request->all());
            $schedule->load(['movie', 'studio']);

            return response()->json(['status' => 'success', 'data' => $schedule], 201);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    public function updateSchedule(Request $request, $id)
    {
        try {
            $schedule = Schedule::findOrFail($id);

            // Check conflict if changing time/studio/date
            if ($request->has(['studio_id', 'date', 'showtime'])) {
                $conflict = Schedule::where('studio_id', $request->studio_id)
                    ->where('date', $request->date)
                    ->where('showtime', $request->showtime)
                    ->where('id', '!=', $id)
                    ->exists();

                if ($conflict) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Schedule conflict: Studio already booked at this time'
                    ], 422);
                }
            }

            $schedule->update($request->all());
            $schedule->load(['movie', 'studio']);

            return response()->json(['status' => 'success', 'data' => $schedule]);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    public function deleteSchedule($id)
    {
        try {
            $schedule = Schedule::findOrFail($id);

            // Check if schedule has bookings
            if ($schedule->bookings()->exists()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Cannot delete schedule with existing bookings'
                ], 422);
            }

            $schedule->delete();
            return response()->json(['status' => 'success', 'message' => 'Schedule deleted successfully']);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    // ============= STUDIOS =============
    public function getStudios()
    {
        try {
            $studios = Studio::withCount('seats')->get();
            return response()->json(['status' => 'success', 'data' => $studios]);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    public function createStudio(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'name' => 'required|string|max:255|unique:studios',
                'capacity' => 'required|integer|min:1',
                'description' => 'nullable|string'
            ]);

            if ($validator->fails()) {
                return response()->json(['status' => 'error', 'errors' => $validator->errors()], 422);
            }

            $studio = Studio::create($request->all());
            return response()->json(['status' => 'success', 'data' => $studio], 201);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    public function updateStudio(Request $request, $id)
    {
        try {
            $studio = Studio::findOrFail($id);
            $studio->update($request->all());
            return response()->json(['status' => 'success', 'data' => $studio]);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    public function deleteStudio($id)
    {
        try {
            $studio = Studio::findOrFail($id);

            // Check if studio has schedules
            if ($studio->schedules()->exists()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Cannot delete studio with existing schedules'
                ], 422);
            }

            $studio->delete();
            return response()->json(['status' => 'success', 'message' => 'Studio deleted successfully']);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    // ============= SEATS =============
    public function getSeats(Request $request)
    {
        try {
            $query = Seat::with('studio');

            if ($request->has('studio_id')) {
                $query->where('studio_id', $request->studio_id);
            }

            $seats = $query->orderBy('row_label')->orderBy('seat_number')->get();
            return response()->json(['status' => 'success', 'data' => $seats]);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    public function createSeat(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'studio_id' => 'required|exists:studios,id',
                'row_label' => 'required|string|max:2',
                'seat_number' => 'required|integer|min:1',
                'type' => 'required|in:regular,vip,premium'
            ]);

            if ($validator->fails()) {
                return response()->json(['status' => 'error', 'errors' => $validator->errors()], 422);
            }

            // Check duplicate seat
            $exists = Seat::where('studio_id', $request->studio_id)
                ->where('row_label', $request->row_label)
                ->where('seat_number', $request->seat_number)
                ->exists();

            if ($exists) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Seat already exists in this studio'
                ], 422);
            }

            $seat = Seat::create($request->all());
            $seat->load('studio');

            return response()->json(['status' => 'success', 'data' => $seat], 201);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    public function updateSeat(Request $request, $id)
    {
        try {
            $seat = Seat::findOrFail($id);
            $seat->update($request->all());
            $seat->load('studio');

            return response()->json(['status' => 'success', 'data' => $seat]);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    public function deleteSeat($id)
    {
        try {
            $seat = Seat::findOrFail($id);
            $seat->delete();
            return response()->json(['status' => 'success', 'message' => 'Seat deleted successfully']);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    // Bulk create seats untuk studio baru
    public function bulkCreateSeats(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'studio_id' => 'required|exists:studios,id',
                'rows' => 'required|array',
                'rows.*' => 'required|string|max:2',
                'seats_per_row' => 'required|integer|min:1',
                'type' => 'required|in:regular,vip,premium'
            ]);

            if ($validator->fails()) {
                return response()->json(['status' => 'error', 'errors' => $validator->errors()], 422);
            }

            $seats = [];
            foreach ($request->rows as $row) {
                for ($i = 1; $i <= $request->seats_per_row; $i++) {
                    $seats[] = [
                        'studio_id' => $request->studio_id,
                        'row_label' => $row,
                        'seat_number' => $i,
                        'type' => $request->type,
                        'created_at' => now(),
                        'updated_at' => now()
                    ];
                }
            }

            Seat::insert($seats);

            return response()->json([
                'status' => 'success',
                'message' => count($seats) . ' seats created successfully'
            ], 201);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    // ============= USERS =============
    public function getUsers()
    {
        try {
            $users = User::orderBy('created_at', 'desc')->get();
            return response()->json(['status' => 'success', 'data' => $users]);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    public function createUser(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'name' => 'required|string|max:255',
                'email' => 'required|email|unique:users',
                'password' => 'required|min:6',
                'role' => 'required|in:customer,admin,cashier'
            ]);

            if ($validator->fails()) {
                return response()->json(['status' => 'error', 'errors' => $validator->errors()], 422);
            }

            $user = User::create([
                'name' => $request->name,
                'email' => $request->email,
                'password' => Hash::make($request->password),
                'role' => $request->role
            ]);

            return response()->json(['status' => 'success', 'data' => $user], 201);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    public function updateUser(Request $request, $id)
    {
        try {
            $user = User::findOrFail($id);

            $validator = Validator::make($request->all(), [
                'email' => 'email|unique:users,email,' . $id,
                'role' => 'in:customer,admin,cashier'
            ]);

            if ($validator->fails()) {
                return response()->json(['status' => 'error', 'errors' => $validator->errors()], 422);
            }

            $data = $request->only(['name', 'email', 'role']);

            if ($request->filled('password')) {
                $data['password'] = Hash::make($request->password);
            }

            $user->update($data);
            return response()->json(['status' => 'success', 'data' => $user]);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    public function deleteUser($id)
    {
        try {
            $user = User::findOrFail($id);

            // Prevent deleting self
            if ($user->id === auth()->id()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Cannot delete your own account'
                ], 422);
            }

            $user->delete();
            return response()->json(['status' => 'success', 'message' => 'User deleted successfully']);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    // Legacy methods untuk backward compatibility
    public function getCustomers()
    {
        return $this->getUsers();
    }

    public function getCashiers()
    {
        try {
            $cashiers = User::where('role', 'cashier')->get();
            return response()->json(['status' => 'success', 'data' => $cashiers]);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    // Remove price methods since price is now in schedules
    public function getPrices()
    {
        return response()->json([
            'status' => 'info',
            'message' => 'Pricing is now managed per schedule. Use schedules endpoint instead.'
        ]);
    }
}
