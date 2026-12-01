<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\ManagementRepository;
use App\Services\AuthService;
use App\Services\MasterService;
use App\Services\ReportsService;
use App\Services\StockService;
use App\Support\HttpException;
use App\Validation\Input;

final class ManagementController
{
    public function master(array $user, string $module): void
    {
        $moduleConfig = MasterService::MAP[$module];
        $repository = new ManagementRepository();
        $edit = $this->findRecordToEdit($repository, $module, $moduleConfig);
        $search = mb_substr((string) ($_GET['q'] ?? ''), 0, 100);
        $listing = $repository->masterListing(
            $moduleConfig,
            $search,
            (int) ($_GET['page'] ?? 1),
            $module === 'gaji',
        );
        $rows = $this->attachHistoryFlags($repository, $module, $moduleConfig, $listing['rows']);
        $stockRecovery = $this->loadStockRecovery($repository, $module);

        // Keep the existing template keys, including the historical aliases u and m.
        render('master', [
            'u' => $user,
            'module' => $module,
            'm' => $moduleConfig,
            'edit' => $edit,
            'rows' => $rows,
            'total' => $listing['total'],
            'page' => $listing['page'],
            'employees' => $repository->employees(),
            'mutations' => $module === 'bahan' ? $repository->stockMovements() : [],
            'rangeTotal' => $this->loadExpenseRangeTotal($repository, $module),
            'stockRecovery' => $stockRecovery,
            'title' => $moduleConfig['title'],
            'user' => $user,
        ]);
    }

    public function save(array $user, string $module, array $data, ?int $id): void
    {
        (new MasterService())->save($user, $module, $data, $id);
    }

    public function delete(array $user, string $module, int $id, array $data): string
    {
        return (new MasterService())->delete($user, $module, $id, $data);
    }

    public function recipes(array $user): void
    {
        $repository = new ManagementRepository();
        $menus = $repository->recipeMenus();
        $selectedMenuId = (int) ($_GET['menu'] ?? ($menus[0]['id_menu'] ?? 0));

        render('recipes', [
            'title' => 'Resep & komposisi',
            'user' => $user,
            'menus' => $menus,
            'id' => $selectedMenuId,
            'recipe' => $repository->recipeDetails($selectedMenuId),
            'ingredients' => $repository->ingredients(),
        ]);
    }

    public function recipe(array $user, int $id, array $data): void
    {
        (new StockService())->recipe($user, $id, $data);
    }

    public function stock(array $user, int $id, array $data): void
    {
        (new StockService())->adjust($user, $id, $data);
    }

    public function report(array $user, bool $dashboard = false): void
    {
        $report = (new ReportsService())->get($_GET);
        render($dashboard ? 'dashboard' : 'reports', [
            'title' => $dashboard ? 'Ringkasan operasional' : 'Laporan penjualan',
            'user' => $user,
            'report' => $report,
        ]);
    }

    public function users(array $user): void
    {
        render('users', [
            'title' => 'Pengguna & akses',
            'user' => $user,
            'users' => (new ManagementRepository())->users(),
        ]);
    }

    public function reset(array $user, int $id, array $data): void
    {
        (new AuthService())->resetPassword($user, $id, $data);
    }

    private function findRecordToEdit(
        ManagementRepository $repository,
        string $module,
        array $moduleConfig,
    ): ?array {
        if (!isset($_GET['edit'])) {
            return null;
        }

        $recordId = Input::integer($_GET['edit'], 'ID', 1, 2147483647);
        $period = $module === 'gaji' ? Input::date($_GET['periode'] ?? '') : null;
        $record = $repository->findMasterRecord($moduleConfig, $recordId, $period);
        if (!$record) {
            throw new HttpException(404, 'Data tidak ditemukan.');
        }

        return $record;
    }

    private function attachHistoryFlags(
        ManagementRepository $repository,
        string $module,
        array $moduleConfig,
        array $rows,
    ): array {
        foreach ($rows as &$row) {
            $recordId = (int) $row[$moduleConfig['pk']];
            $row['_has_history'] = match ($module) {
                'menu' => $repository->menuHasHistory($recordId),
                'karyawan' => $repository->employeeHasSalary($recordId),
                default => false,
            };
        }
        unset($row);

        return $rows;
    }

    private function loadStockRecovery(ManagementRepository $repository, string $module): ?array
    {
        if ($module !== 'bahan' || !isset($_GET['stock'])) {
            return null;
        }

        $ingredientId = Input::integer($_GET['stock'], 'Bahan', 1, 2147483647);
        $ingredient = $repository->ingredient($ingredientId);
        if (!$ingredient) {
            throw new HttpException(404, 'Bahan tidak ditemukan.');
        }

        return $ingredient;
    }

    private function loadExpenseRangeTotal(ManagementRepository $repository, string $module): mixed
    {
        if ($module !== 'pengeluaran') {
            return null;
        }

        $from = Input::date($_GET['from'] ?? date('Y-m-01'));
        $to = Input::date($_GET['to'] ?? date('Y-m-d'));

        return $repository->expenseTotal($from, $to);
    }
}
