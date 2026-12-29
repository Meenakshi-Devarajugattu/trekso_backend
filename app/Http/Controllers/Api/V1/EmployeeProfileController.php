<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class EmployeeProfileController extends Controller
{
    /**
     * Fields an employee is allowed to update on their own profile.
     */
    private const UPDATABLE_FIELDS = ['phone', 'address', 'department'];

    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $employee = $user->employee;

        if (!$employee) {
            return ApiResponse::error('Employee profile not found.', 404);
        }

        return ApiResponse::success(
            'Employee profile retrieved successfully.',
            $this->profileData($user, $employee)
        );
    }

    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        $employee = $user->employee;

        if (!$employee) {
            return ApiResponse::error('Employee profile not found.', 404);
        }

        $submittedFields = array_keys($request->all());
        $unsupportedFields = array_values(
            array_diff($submittedFields, self::UPDATABLE_FIELDS)
        );

        if (!empty($unsupportedFields)) {
            return ApiResponse::error(
                'Only permitted profile fields can be updated.',
                422,
                ['unsupported_fields' => $unsupportedFields]
            );
        }

        $validator = Validator::make($request->all(), [
            'phone' => ['sometimes', 'required', 'string', 'max:15'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'department' => ['sometimes', 'nullable', 'string', 'max:100'],
        ]);

        if ($validator->fails()) {
            return ApiResponse::error(
                'Validation failed.',
                422,
                $validator->errors()
            );
        }

        $validated = $validator->validated();

        if (empty($validated)) {
            return ApiResponse::error(
                'Please provide at least one permitted field to update.',
                422
            );
        }

        DB::transaction(function () use ($user, $employee, $validated) {
            if (array_key_exists('phone', $validated)) {
                // Phone is stored on the users table in the current schema.
                $user->phone = $validated['phone'];
                $user->save();
            }

            if (array_key_exists('address', $validated)) {
                $employee->address = $validated['address'];
            }

            if (array_key_exists('department', $validated)) {
                $employee->department = $validated['department'];
            }

            if ($employee->isDirty()) {
                $employee->save();
            }
        });

        return ApiResponse::success(
            'Employee profile updated successfully.',
            $this->profileData($user, $employee->refresh())
        );
    }

    /**
     * Build the safe profile payload returned to the authenticated employee.
     */
    private function profileData(User $user, Employee $employee): array
    {
        return [
            'id' => $employee->id,
            'employee_code' => $employee->employee_code,
            'full_name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'address' => $employee->address,
            'department' => $employee->department,
            'designation' => $employee->designation,
            'office_location' => $employee->office_location,
            'joining_date' => $employee->joining_date?->format('Y-m-d'),
        ];
    }
}
