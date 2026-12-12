<?php

namespace App\Actions\CategoryEmployee;

use App\Models\Category;
use App\Models\CategoryEmployee;
use App\Models\User;
use Exception;

/**
 * Sets the employees of one main category in one go (the row's All / Clear).
 * Employees outside $scope (another branch's staff) keep their place.
 */
class SyncAction
{
    /**
     * @param  list<int>  $employeeIds  who should be listed, out of $scope
     * @param  list<int>  $scope  the employees the page showed
     * @return array{success: bool, message: string}
     */
    public function execute(int $categoryId, array $employeeIds, array $scope): array
    {
        try {
            if (! Category::query()->whereKey($categoryId)->exists()) {
                throw new Exception('Category not found.', 1);
            }
            $employeeIds = User::query()->employee()->whereKey(array_intersect($employeeIds, $scope))->pluck('id')->map(fn ($id): int => (int) $id)->all();

            CategoryEmployee::query()
                ->where('category_id', $categoryId)
                ->whereIn('employee_id', $scope)
                ->whereNotIn('employee_id', $employeeIds ?: [0])
                ->delete();

            $existing = CategoryEmployee::query()->where('category_id', $categoryId)->pluck('employee_id')->map(fn ($id): int => (int) $id)->all();
            foreach (array_diff($employeeIds, $existing) as $employeeId) {
                CategoryEmployee::create(['category_id' => $categoryId, 'employee_id' => $employeeId]);
            }

            $return = ['success' => true, 'message' => 'Category staff updated.'];
        } catch (\Throwable $th) {
            $return = ['success' => false, 'message' => $th->getMessage()];
        }

        return $return;
    }
}
