<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\Language;
use App\Models\Role;
use App\Models\User;
use App\Services\ImageService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Yajra\DataTables\DataTables;

class UserController extends Controller
{
    public function index()
    {
        return view('backend.pages.users.index');
    }

    public function create()
    {
        $roles = Role::pluck('name', 'id');
        $languages = Language::pluck('name', 'id');
        $html = view('backend.pages.users.create', compact('roles', 'languages'))->render();

        return response()->json([
            'success' => true,
            'html' => $html,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'phone' => 'nullable|string|max:20',
            'password' => 'required|string|min:6|confirmed',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'signup_date' => 'nullable|date',
            'lang_id' => 'nullable|exists:languages,id',
            'role_id' => 'required|exists:roles,id',
        ]);

        $data = $request->except(['password_confirmation', 'image']);

        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->password);
        }

        if ($request->hasFile('image')) {
            $data['image'] = ImageService::upload($request->file('image'), 'users');
        }

        if ($request->filled('signup_date')) {
            $data['email_verified_at'] = now();
        }

        User::create($data);

        return response()->json([
            'success' => true,
            'message' => 'User created successfully',
        ]);
    }

    public function list()
    {
        if (request()->ajax()) {
            $data = User::with(['role', 'language'])->select('id', 'name', 'email', 'phone', 'image', 'role_id', 'signup_date', 'created_at')->when(! request()->filled('order'), fn ($q) => $q->latest());

            return DataTables::of($data)
                ->addColumn('image', function ($row) {
                    $imagePath = ImageService::getUrl($row->image, asset('assets/img/utils/no-image.png'));
                    if ($row->image) {
                        return '<img src="'.e($imagePath).'" alt="'.e($row->name).'" class="user-avatar">';
                    }

                    return '<div class="user-avatar d-flex align-items-center justify-content-center bg-light"><i class="fas fa-user text-muted"></i></div>';
                })
                ->editColumn('name', function ($row) {
                    // Names are typed in at signup and this column is rendered as HTML, so it must be escaped.
                    return '<div class="d-flex align-items-center">'.e($row->name).'</div>';
                })
                // email and phone are hidden on the User model (privacy), so serialising the row drops them: add them explicitly.
                ->editColumn('email', function ($row) {
                    return e($row->email);
                })
                ->editColumn('phone', function ($row) {
                    return $row->phone ? e($row->phone) : '<span class="text-muted">N/A</span>';
                })
                ->addColumn('role', function ($row) {
                    $roleName = $row->role ? $row->role->name : 'N/A';

                    return '<span class="badge bg-primary">'.$roleName.'</span>';
                })
                ->editColumn('created_at', function ($row) {
                    return $row->signup_date ? Carbon::parse($row->signup_date)->format('d M Y') : 'N/A';
                })
                ->addColumn('action', function ($row) {
                    $edit = '<button data-url="'.route('admin.users.edit', $row->id).'" data-modal-parent="#crudModal" class="btn btn-sm btn-primary open_modal_btn"><i class="fas fa-edit"></i></button>';
                    $delete = '<button data-url="'.route('admin.users.delete', $row->id).'" class="btn btn-sm btn-danger crud_delete_btn"><i class="fas fa-trash"></i></button>';

                    return $edit.' '.$delete;
                })
                ->filterColumn('role', fn ($q, $keyword) => $q->whereHas('role', fn ($r) => $r->where('name', 'like', "%{$keyword}%")))
                ->orderColumn('role', fn ($q, $direction) => $q->orderBy(\App\Models\Role::select('name')->whereColumn('roles.id', 'users.role_id'), $direction))
                ->filterColumn('created_at', fn ($q, $keyword) => $q->where('signup_date', 'like', "%{$keyword}%"))
                ->orderColumn('created_at', fn ($q, $direction) => $q->orderBy('signup_date', $direction))
                ->rawColumns(['image', 'name', 'phone', 'role', 'action'])

                ->make(true);
        }

        return abort(404);
    }

    public function edit($id)
    {
        $user = User::find($id);
        if (! $user) {
            return abort(404);
        }

        $roles = Role::pluck('name', 'id');
        $languages = Language::pluck('name', 'id');

        $html = view('backend.pages.users.edit', compact('user', 'roles', 'languages'))->render();

        return response()->json([
            'success' => true,
            'html' => $html,
        ]);
    }

    public function update(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,'.$request->id,
            'phone' => 'nullable|string|max:20',
            'password' => 'nullable|string|min:6|confirmed',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'signup_date' => 'nullable|date',
            'lang_id' => 'nullable|exists:languages,id',
            'role_id' => 'required|exists:roles,id',
        ]);

        $user = User::find($request->id);
        $data = $request->except(['password_confirmation', 'image']);

        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->password);
        } else {
            unset($data['password']);
        }

        // Handle image removal
        if ($request->has('remove_image') && $request->remove_image == '1') {
            if ($user->image) {
                ImageService::delete($user->image);
                $data['image'] = null;
            }
        }
        // Handle new image upload
        elseif ($request->hasFile('image')) {
            $data['image'] = ImageService::upload($request->file('image'), 'users', $user->image);
        }

        if ($request->filled('signup_date')) {
            $data['email_verified_at'] = now();
        }

        $user->update($data);

        return response()->json([
            'success' => true,
            'message' => 'User updated successfully',
        ]);
    }

    public function delete($id)
    {
        $user = User::find($id);
        if (! $user) {
            return abort(404);
        }

        // Delete user image
        if ($user->image) {
            ImageService::delete($user->image);
        }

        $user->delete();

        return response()->json([
            'success' => true,
            'message' => 'User deleted successfully',
        ]);
    }
}
