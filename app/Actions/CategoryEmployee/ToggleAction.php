<?php

namespace App\Actions\CategoryEmployee;

use App\Models\Category;
use App\Models\CategoryEmployee;
use App\Models\User;
use Exception;

/**
 * Lists or unlists one employee for the services of one main category.
 */
class ToggleAction
{
    /**
     * @return array{success: bool, message: string, data?: array{assigned: bool}}
     */
    public function execute(int $categoryId, int $employeeId): array
    {
        try {
            if (! Category::query()->whereKey($categoryId)->exists()) {
                throw new Exception('Category not found.', 1);
            }
            if (! User::query()->employee()->whereKey($employeeId)->exists()) {
                throw new Exception('Employee not found.', 1);
            }

            $link = CategoryEmployee::query()->where('category_id', $categoryId)->where('employee_id', $employeeId)->first();
            if ($link) {
                $link->delete();
            } else {
                CategoryEmployee::create(['category_id' => $categoryId, 'employee_id' => $employeeId]);
            }

            $return = ['success' => true, 'message' => $link ? 'Employee removed from the category.' : 'Employee added to the category.', 'data' => ['assigned' => ! $link]];
        } catch (\Throwable $th) {
            $return = ['success' => false, 'message' => $th->getMessage()];
        }

        return $return;
    }
}
