<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class EmployeeController extends Controller
{
    public function index(): JsonResponse
    {
        $employees = Employee::query()
            ->select(['id', 'user_id', 'employee_code', 'department', 'designation', 'office_location', 'joining_date'])
            ->get();

        return ApiResponse::success('Employees retrieved successfully.', $employees);
    }

    public function show(int $id): JsonResponse
    {
        $employee = Employee::query()
            ->select(['id', 'user_id', 'employee_code', 'department', 'designation', 'office_location', 'joining_date'])
            ->find($id);

        if (!$employee) {
            return ApiResponse::error('Employee not found.', 404);
        }

        return ApiResponse::success('Employee details retrieved successfully.', $employee);
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'phone' => 'nullable|string|max:20',
            'password' => 'required|string|min:8',
            'employee_code' => 'required|string|max:50|unique:employees,employee_code',
            'department' => 'required|string|max:100',
            'designation' => 'required|string|max:100',
            'office_location' => 'nullable|string|max:150',
            'joining_date' => 'required|date',
        ]);

        if ($validator->fails()) {
            return ApiResponse::error('Validation failed.', 422, $validator->errors());
        }

        $validated = $validator->validated();

        $employee = DB::transaction(function () use ($validated) {
            $employeeRole = Role::where('name', 'Employee')->firstOrFail();

            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
                'password' => Hash::make($validated['password']),
            ]);

            $employee = Employee::create([
                'user_id' => $user->id,
                'employee_code' => $validated['employee_code'],
                'department' => $validated['department'],
                'designation' => $validated['designation'],
                'office_location' => $validated['office_location'] ?? null,
                'joining_date' => $validated['joining_date'],
            ]);

            $user->roles()->attach($employeeRole->id);

            return $employee;
        });

        $employee->load('user:id,name,email,phone');

        return ApiResponse::success('Employee created successfully.', $employee, 201);
    }
}