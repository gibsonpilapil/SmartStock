<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class ReportController extends Controller
{
    /**
     * The combined Reports & Sales History page.
     *
     * All figures come from the sales records themselves (Sale totals and
     * SaleItem lines of COMPLETED sales), so the summary, the per-product
     * aggregates, the per-cashier audit and the sales list below always
     * reconcile with each other. The previous implementation estimated
     * revenue from stock_out transactions (quantity x current price), which
     * also counted waste and shelf-audit adjustments as sales and could
     * disagree with the Sales History totals.
     */
    public function index(Request $request)
    {
        [$startDate, $endDate, $period] = $this->resolveRange($request);
        [$role, $userId] = $this->viewer();
        $storeUserIds = $this->storeUserIds($role, $userId);
        $cashierId = $this->resolveCashierId($request, $role, $userId);

        $baseSales = $this->salesBase($startDate, $endDate, $storeUserIds, $cashierId);
        $completedSales = (clone $baseSales)->where('status', 'completed');

        $totalRevenue = (float) (clone $completedSales)->sum('total_amount');

        $aggregates = $this->itemAggregates($startDate, $endDate, $storeUserIds, $cashierId);
        $mapAggregate = function ($item) {
            $item->total_sold = (int) $item->total_sold;
            $item->transaction_count = (int) $item->transaction_count;
            $item->revenue = (float) $item->revenue;
            return $item;
        };
        $detailedSales = (clone $aggregates)->get()->map($mapAggregate);
        $topProducts = (clone $aggregates)->limit(5)->get()->map($mapAggregate);

        // Per-cashier audit summary for the same period/store scope.
        $perCashier = $this->perCashierSummary($baseSales);

        // Sales History section (the former standalone /sales page).
        $salesQuery = $this->salesSectionQuery($request, $startDate, $endDate, $storeUserIds, $cashierId);
        $sales = (clone $salesQuery)->paginate(15)->withQueryString();
        $salesMetrics = $this->salesSectionMetrics($salesQuery, $storeUserIds, $cashierId);

        return inertia('Reports/Index', [
            'topProducts' => $topProducts,
            'period' => $period,
            'totalRevenue' => $totalRevenue,
            'detailedSales' => $detailedSales,
            'perCashier' => $perCashier,
            'cashiers' => $this->cashierOptions($role, $storeUserIds),
            'selectedCashierId' => $cashierId,
            'cashierActivity' => $this->cashierActivity($cashierId, $storeUserIds),
            'sales' => $sales,
            'salesMetrics' => $salesMetrics,
            'filters' => [
                'search' => (string) $request->input('search', ''),
                'payment_method' => (string) $request->input('payment_method', ''),
                'status' => (string) $request->input('status', ''),
                'customer_type' => (string) $request->input('customer_type', ''),
                'period' => $period,
                'start_date' => (string) $request->input('start_date', ''),
                'end_date' => (string) $request->input('end_date', ''),
                'cashier_id' => $cashierId ? (string) $cashierId : '',
            ],
        ] + $this->loyaltyMetrics($startDate));
    }

    /** [role, id] of the web session viewer. */
    private function viewer(): array
    {
        return [session('user_role'), session('user_id') ? (int) session('user_id') : null];
    }

    /**
     * User ids that belong to the viewer's store (the Manager/store owner
     * plus every user they created), or null when the viewer sees all
     * stores (Admin, or no session context as in legacy calls).
     */
    private function storeUserIds(?string $role, ?int $userId): ?array
    {
        if (!$role || !$userId || $role === 'Admin') {
            return null;
        }

        $ownerId = $userId;
        if (in_array($role, ['Cashier', 'Staff'])) {
            $ownerId = User::find($userId)?->getStoreOwnerId() ?? $userId;
        }

        return User::where('id', $ownerId)
            ->orWhere('created_by', $ownerId)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * The cashier the report is audited for. Cashier/Staff viewers are
     * always locked to themselves — their audit is separate by
     * construction. Admin/Manager may pick any cashier via ?cashier_id=.
     */
    private function resolveCashierId(Request $request, ?string $role, ?int $userId): ?int
    {
        if (in_array($role, ['Cashier', 'Staff'])) {
            return $userId;
        }

        return $request->filled('cashier_id') ? (int) $request->input('cashier_id') : null;
    }

    /**
     * Unified period range for the whole combined page. Accepts the Sales
     * History vocabulary (today / this_week / this_month / custom /
     * single_day) and the old Reports vocabulary (daily / weekly /
     * monthly) as aliases. Returns [start, end, canonicalPeriod].
     */
    private function resolveRange(Request $request): array
    {
        $period = (string) $request->input('period', '');

        switch ($period) {
            case 'today':
            case 'daily':
                return [Carbon::today()->startOfDay(), Carbon::today()->endOfDay(), 'today'];
            case 'this_week':
            case 'weekly':
                return [Carbon::now()->startOfWeek()->startOfDay(), Carbon::now()->endOfWeek()->endOfDay(), 'this_week'];
            case 'custom':
                $start = $request->filled('start_date')
                    ? Carbon::parse($request->input('start_date'))->startOfDay()
                    : Carbon::now()->startOfMonth()->startOfDay();
                $end = $request->filled('end_date')
                    ? Carbon::parse($request->input('end_date'))->endOfDay()
                    : Carbon::now()->endOfMonth()->endOfDay();
                return [$start, $end, 'custom'];
            case 'single_day':
                $date = $request->filled('selected_date')
                    ? Carbon::parse($request->input('selected_date'))
                    : Carbon::today();
                return [$date->copy()->startOfDay(), $date->copy()->endOfDay(), 'single_day'];
            case 'this_month':
            case 'monthly':
            default:
                return [Carbon::now()->startOfMonth()->startOfDay(), Carbon::now()->endOfMonth()->endOfDay(), 'this_month'];
        }
    }

    /** Sales in range, scoped to the viewer's store and the audited cashier. */
    private function salesBase(Carbon $startDate, Carbon $endDate, ?array $storeUserIds, ?int $cashierId)
    {
        $query = Sale::query()->whereBetween('sales.created_at', [$startDate, $endDate]);

        if ($storeUserIds !== null) {
            $query->whereIn('sales.user_id', $storeUserIds ?: [0]);
        }

        if ($cashierId) {
            $query->where('sales.user_id', $cashierId);
        }

        return $query;
    }

    /**
     * Per-product aggregates from SaleItem lines of completed sales:
     * units sold, revenue at the price actually charged (subtotal), and
     * the number of distinct sales the product appeared in.
     */
    private function itemAggregates(Carbon $startDate, Carbon $endDate, ?array $storeUserIds, ?int $cashierId)
    {
        $query = SaleItem::query()
            ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->where('sales.status', 'completed')
            ->whereBetween('sales.created_at', [$startDate, $endDate])
            ->select(
                'sale_items.product_id',
                DB::raw('SUM(sale_items.quantity) as total_sold'),
                DB::raw('SUM(sale_items.subtotal) as revenue'),
                DB::raw('COUNT(DISTINCT sale_items.sale_id) as transaction_count')
            )
            ->groupBy('sale_items.product_id')
            ->orderByDesc(DB::raw('SUM(sale_items.quantity)'))
            ->with('product.category');

        if ($storeUserIds !== null) {
            $query->whereIn('sales.user_id', $storeUserIds ?: [0]);
        }

        if ($cashierId) {
            $query->where('sales.user_id', $cashierId);
        }

        return $query;
    }

    /** Grouped audit totals per cashier for the period/store scope. */
    private function perCashierSummary($baseSales): array
    {
        return (clone $baseSales)
            ->select(
                'user_id',
                DB::raw("SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_count"),
                DB::raw("SUM(CASE WHEN status = 'completed' THEN total_amount ELSE 0 END) as total_revenue"),
                DB::raw("SUM(CASE WHEN status = 'completed' AND member_id IS NOT NULL THEN 1 ELSE 0 END) as member_count"),
                DB::raw("SUM(CASE WHEN status = 'completed' AND member_id IS NULL THEN 1 ELSE 0 END) as visitor_count"),
                DB::raw("SUM(CASE WHEN status = 'voided' THEN 1 ELSE 0 END) as voided_count")
            )
            ->groupBy('user_id')
            ->with('user')
            ->get()
            ->map(fn ($row) => [
                'user_id' => (int) $row->user_id,
                'cashier_name' => $row->user?->name ?? 'Unknown user',
                'cashier_role' => $row->user?->role ?? '',
                'completed_count' => (int) $row->completed_count,
                'total_revenue' => (float) $row->total_revenue,
                'member_count' => (int) $row->member_count,
                'visitor_count' => (int) $row->visitor_count,
                'voided_count' => (int) $row->voided_count,
            ])
            ->sortByDesc('total_revenue')
            ->values()
            ->all();
    }

    /** Users the viewer may pick from the cashier audit dropdown. */
    private function cashierOptions(?string $role, ?array $storeUserIds)
    {
        if (in_array($role, ['Cashier', 'Staff'])) {
            return [];
        }

        $query = User::whereIn('role', ['Cashier', 'Staff', 'Manager'])->orderBy('name');

        if ($storeUserIds !== null) {
            $query->whereIn('id', $storeUserIds ?: [0]);
        }

        return $query->get(['id', 'name', 'role']);
    }

    /**
     * The selected cashier's recent audit trail. Activity logs were
     * already recorded per user by ActivityLogger; this is the first
     * place they are actually displayed.
     */
    private function cashierActivity(?int $cashierId, ?array $storeUserIds)
    {
        if (!$cashierId) {
            return [];
        }

        if ($storeUserIds !== null && !in_array($cashierId, $storeUserIds)) {
            return [];
        }

        return ActivityLog::with('user')
            ->where('user_id', $cashierId)
            ->latest('id')
            ->limit(50)
            ->get();
    }

    /**
     * The Sales History list query: unified period range plus the former
     * Sales page filters (search / customer type / payment / status),
     * store-scoped and cashier-filtered like everything else on the page.
     */
    private function salesSectionQuery(Request $request, Carbon $startDate, Carbon $endDate, ?array $storeUserIds, ?int $cashierId)
    {
        $query = $this->salesBase($startDate, $endDate, $storeUserIds, $cashierId)
            ->with(['items.product', 'user', 'member']);

        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('invoice_no', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhere('payment_reference', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('member', function ($mq) use ($search) {
                        $mq->where('name', 'like', "%{$search}%")
                            ->orWhere('slp_id', 'like', "%{$search}%")
                            ->orWhere('barcode', 'like', "%{$search}%")
                            ->orWhere('contact_number', 'like', "%{$search}%");
                    });
            });
        }

        if ($request->filled('customer_type')) {
            if ($request->input('customer_type') === 'member') {
                $query->whereNotNull('member_id');
            } elseif ($request->input('customer_type') === 'visitor') {
                $query->whereNull('member_id');
            }
        }

        if ($request->filled('payment_method')) {
            $query->where('payment_method', $request->input('payment_method'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        return $query->latest('id');
    }

    /** Summary metrics for the filtered Sales History section. */
    private function salesSectionMetrics($salesQuery, ?array $storeUserIds, ?int $cashierId): array
    {
        $completed = (clone $salesQuery)->where('status', 'completed');
        $member = (clone $completed)->whereNotNull('member_id');
        $visitor = (clone $completed)->whereNull('member_id');

        $todayQuery = Sale::query()
            ->whereBetween('created_at', [Carbon::today()->startOfDay(), Carbon::today()->endOfDay()])
            ->where('status', 'completed');
        if ($storeUserIds !== null) {
            $todayQuery->whereIn('user_id', $storeUserIds ?: [0]);
        }
        if ($cashierId) {
            $todayQuery->where('user_id', $cashierId);
        }

        return [
            'todayRevenue' => (float) $todayQuery->sum('total_amount'),
            'totalRevenue' => (float) (clone $completed)->sum('total_amount'),
            'totalCompleted' => (clone $completed)->count(),
            'memberRevenue' => (float) (clone $member)->sum('total_amount'),
            'memberCount' => (clone $member)->count(),
            'visitorRevenue' => (float) (clone $visitor)->sum('total_amount'),
            'visitorCount' => (clone $visitor)->count(),
        ];
    }

    /**
     * SLP member loyalty metrics for the report period.
     */
    private function loyaltyMetrics($startDate)
    {
        // Tenant scoping: loyalty figures and top members only cover the
        // caller's store (Admin sees all stores). Member::forUser resolves
        // the web session user in this controller.
        $memberIds = \App\Models\Member::forUser()->pluck('members.id')->all();

        $earned = \App\Models\MemberPointTransaction::where('type', 'earn')
            ->whereIn('member_id', $memberIds)
            ->where('created_at', '>=', $startDate)
            ->sum('points');

        $redeemed = \App\Models\MemberPointTransaction::where('type', 'redeem')
            ->whereIn('member_id', $memberIds)
            ->where('created_at', '>=', $startDate)
            ->sum('points');

        $redeemedValue = (float) \App\Models\MemberPointTransaction::where('type', 'redeem')
            ->whereIn('member_id', $memberIds)
            ->where('created_at', '>=', $startDate)
            ->sum('value');

        $topMembers = \App\Models\Member::forUser()
            ->orderByDesc('total_points_earned')
            ->limit(5)
            ->get(['id', 'name', 'slp_id', 'points_balance', 'credit_balance', 'total_points_earned']);

        return [
            'loyalty' => [
                'points_earned' => (int) $earned,
                'points_redeemed' => (int) $redeemed,
                'credit_redeemed' => $redeemedValue,
                'top_members' => $topMembers,
            ],
        ];
    }

    public function export(Request $request)
    {
        $format = strtolower((string) $request->get('format', 'excel'));

        // Same Sale-based figures as the combined Reports page, honouring
        // the same period, store scope and cashier audit selection.
        [$startDate, $endDate, $period] = $this->resolveRange($request);
        [$role, $userId] = $this->viewer();
        $storeUserIds = $this->storeUserIds($role, $userId);
        $cashierId = $this->resolveCashierId($request, $role, $userId);

        $periodLabel = match ($period) {
            'today' => 'Daily Performance (' . $startDate->format('F d, Y') . ')',
            'this_week' => 'Weekly Performance (' . $startDate->format('M d, Y') . ' to ' . $endDate->format('M d, Y') . ')',
            default => 'Monthly Performance (' . $startDate->format('M d, Y') . ' to ' . $endDate->format('M d, Y') . ')',
        };

        // $baseQuery is only counted by the export builders (total sales
        // transactions recorded) — now completed sales in scope.
        $baseQuery = $this->salesBase($startDate, $endDate, $storeUserIds, $cashierId)
            ->where('status', 'completed');

        $sales = $this->itemAggregates($startDate, $endDate, $storeUserIds, $cashierId)
            ->get()
            ->map(function ($item) {
                $item->total_sold = (int) $item->total_sold;
                $item->revenue = (float) $item->revenue;
                return $item;
            });

        // Per-cashier audit for the same scope, so the exported file
        // carries the audit table the combined page shows. salesBase
        // already carries the cashier selection: a selected cashier
        // yields just their row, no selection yields every cashier in
        // scope. The label names the audited cashier on the file itself.
        $cashierAudit = $this->perCashierSummary(
            $this->salesBase($startDate, $endDate, $storeUserIds, $cashierId)
        );
        $cashierLabel = $cashierId
            ? (User::find($cashierId)?->name ?? 'Unknown user')
            : 'All Cashiers';

        $dateSuffix = date('Y-m-d');

        if ($format === 'csv') {
            return $this->exportCsv($sales, $period, $periodLabel, $dateSuffix, $startDate, $baseQuery, $cashierAudit, $cashierLabel);
        }

        return $this->exportExcelXml($sales, $period, $periodLabel, $dateSuffix, $startDate, $baseQuery, $cashierAudit, $cashierLabel);
    }

    /**
     * Professional, branded Excel XML spreadsheet with executive KPIs, product performance,
     * category distribution, and SLP member loyalty activity.
     */
    private function exportExcelXml($sales, string $period, string $periodLabel, string $dateSuffix, $startDate, $baseQuery, array $cashierAudit = [], string $cashierLabel = 'All Cashiers')
    {
        $filename = 'monthly_performance_report_' . $period . '_' . $dateSuffix . '.xls';

        // 1. Process Product & Category aggregates
        $totalRevenue = 0.0;
        $totalUnitsSold = 0;
        $productRows = [];
        $categoryStats = [];

        foreach ($sales as $item) {
            if (!$item->product) continue;
            $p = $item->product;
            $qty = (int) $item->total_sold;
            $price = (float) $p->unit_price;
            // Revenue recorded on the sale lines when available (Sale-based
            // aggregates), falling back to quantity x current price.
            $rev = isset($item->revenue) ? (float) $item->revenue : $qty * $price;

            $totalRevenue += $rev;
            $totalUnitsSold += $qty;

            $catName = $p->category->name ?? 'Uncategorized';
            if (!isset($categoryStats[$catName])) {
                $categoryStats[$catName] = [
                    'name' => $catName,
                    'products_count' => 0,
                    'units_sold' => 0,
                    'revenue' => 0.0,
                ];
            }
            $categoryStats[$catName]['products_count']++;
            $categoryStats[$catName]['units_sold'] += $qty;
            $categoryStats[$catName]['revenue'] += $rev;

            $productRows[] = [
                'barcode' => $p->barcode ?: 'N/A',
                'name' => $p->name,
                'category' => $catName,
                'stock' => $p->quantity ?? 0,
                'units_sold' => $qty,
                'unit_price' => $price,
                'revenue' => $rev,
            ];
        }

        uasort($categoryStats, fn($a, $b) => $b['revenue'] <=> $a['revenue']);

        // 2. Query KPIs
        $totalTxns = (int) (clone $baseQuery)->count();
        $avgTicket = $totalTxns > 0 ? ($totalRevenue / $totalTxns) : 0;
        $loyalty = $this->loyaltyMetrics($startDate)['loyalty'];
        $userName = session('user_name') ?: (auth()->user()->name ?? 'Manager');

        $headers = [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        $callback = function () use (
            $productRows, $categoryStats, $totalRevenue, $totalUnitsSold, $totalTxns,
            $avgTicket, $loyalty, $periodLabel, $userName, $cashierAudit, $cashierLabel
        ) {
            $out = fopen('php://output', 'w');

            fwrite($out, '<?xml version="1.0" encoding="UTF-8"?>' . "\n");
            fwrite($out, '<?mso-application progid="Excel.Sheet"?>' . "\n");
            fwrite($out, '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"' . "\n");
            fwrite($out, ' xmlns:o="urn:schemas-microsoft-com:office:office"' . "\n");
            fwrite($out, ' xmlns:x="urn:schemas-microsoft-com:office:excel"' . "\n");
            fwrite($out, ' xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"' . "\n");
            fwrite($out, ' xmlns:html="http://www.w3.org/TR/REC-html40">' . "\n");

            // Define Styles with explicit fonts, backgrounds, borders, and number formats
            fwrite($out, '<Styles>' . "\n");
            fwrite($out, ' <Style ss:ID="Default" ss:Name="Normal"><Alignment ss:Vertical="Center"/><Font ss:FontName="Segoe UI" ss:Size="10" ss:Color="#1F2937"/></Style>' . "\n");
            
            // Title Header Banner
            fwrite($out, ' <Style ss:ID="Title"><Alignment ss:Horizontal="Left" ss:Vertical="Center"/><Font ss:FontName="Segoe UI" ss:Size="14" ss:Bold="1" ss:Color="#1E3A8A"/></Style>' . "\n");
            fwrite($out, ' <Style ss:ID="SubTitle"><Alignment ss:Horizontal="Left" ss:Vertical="Center"/><Font ss:FontName="Segoe UI" ss:Size="10" ss:Italic="1" ss:Color="#4B5563"/></Style>' . "\n");
            fwrite($out, ' <Style ss:ID="MetaLabel"><Alignment ss:Horizontal="Left" ss:Vertical="Center"/><Font ss:FontName="Segoe UI" ss:Size="10" ss:Bold="1" ss:Color="#374151"/></Style>' . "\n");
            fwrite($out, ' <Style ss:ID="MetaVal"><Alignment ss:Horizontal="Left" ss:Vertical="Center"/><Font ss:FontName="Segoe UI" ss:Size="10" ss:Color="#111827"/></Style>' . "\n");

            // Table Header Row Style (Identical to SaleController)
            fwrite($out, ' <Style ss:ID="TableHeader">' . "\n");
            fwrite($out, '  <Alignment ss:Horizontal="Center" ss:Vertical="Center" ss:WrapText="1"/>' . "\n");
            fwrite($out, '  <Borders>' . "\n");
            fwrite($out, '   <Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="2" ss:Color="#1E293B"/>' . "\n");
            fwrite($out, '   <Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#94A3B8"/>' . "\n");
            fwrite($out, '   <Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#94A3B8"/>' . "\n");
            fwrite($out, '   <Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#94A3B8"/>' . "\n");
            fwrite($out, '  </Borders>' . "\n");
            fwrite($out, '  <Font ss:FontName="Segoe UI" ss:Size="10" ss:Bold="1" ss:Color="#FFFFFF"/>' . "\n");
            fwrite($out, '  <Interior ss:Color="#0F172A" ss:Pattern="Solid"/>' . "\n");
            fwrite($out, ' </Style>' . "\n");

            // Data Cell Styles
            fwrite($out, ' <Style ss:ID="CellLeft"><Alignment ss:Horizontal="Left" ss:Vertical="Center"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/><Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/></Borders></Style>' . "\n");
            fwrite($out, ' <Style ss:ID="CellCenter"><Alignment ss:Horizontal="Center" ss:Vertical="Center"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/><Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/></Borders></Style>' . "\n");
            fwrite($out, ' <Style ss:ID="CellCode"><Alignment ss:Horizontal="Center" ss:Vertical="Center"/><Font ss:FontName="Consolas" ss:Bold="1" ss:Color="#2563EB"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/><Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/></Borders></Style>' . "\n");
            fwrite($out, ' <Style ss:ID="CellQty"><Alignment ss:Horizontal="Right" ss:Vertical="Center"/><NumberFormat ss:Format="#,##0"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/><Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/></Borders></Style>' . "\n");
            fwrite($out, ' <Style ss:ID="CellCurrency"><Alignment ss:Horizontal="Right" ss:Vertical="Center"/><NumberFormat ss:Format="&quot;₱&quot;#,##0.00"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/><Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/></Borders></Style>' . "\n");
            fwrite($out, ' <Style ss:ID="CellCurrencyBold"><Alignment ss:Horizontal="Right" ss:Vertical="Center"/><Font ss:Bold="1" ss:Color="#111827"/><NumberFormat ss:Format="&quot;₱&quot;#,##0.00"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/><Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/></Borders></Style>' . "\n");
            fwrite($out, ' <Style ss:ID="CellPercent"><Alignment ss:Horizontal="Right" ss:Vertical="Center"/><NumberFormat ss:Format="0.0&quot;%&quot;"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/><Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/></Borders></Style>' . "\n");

            // Summary Section Styles (Identical to SaleController)
            fwrite($out, ' <Style ss:ID="SumHeader"><Alignment ss:Horizontal="Left" ss:Vertical="Center"/><Font ss:Bold="1" ss:Size="11" ss:Color="#FFFFFF"/><Interior ss:Color="#1E3A8A" ss:Pattern="Solid"/></Style>' . "\n");
            fwrite($out, ' <Style ss:ID="SumLabel"><Alignment ss:Horizontal="Left" ss:Vertical="Center"/><Font ss:Bold="1" ss:Color="#374151"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/><Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/></Borders></Style>' . "\n");
            fwrite($out, ' <Style ss:ID="SumVal"><Alignment ss:Horizontal="Right" ss:Vertical="Center"/><Font ss:Bold="1" ss:Color="#111827"/><NumberFormat ss:Format="#,##0"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/><Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/></Borders></Style>' . "\n");
            fwrite($out, ' <Style ss:ID="SumValText"><Alignment ss:Horizontal="Right" ss:Vertical="Center"/><Font ss:Bold="1" ss:Color="#111827"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/><Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/></Borders></Style>' . "\n");
            fwrite($out, ' <Style ss:ID="SumCurrency"><Alignment ss:Horizontal="Right" ss:Vertical="Center"/><Font ss:Bold="1" ss:Color="#111827"/><NumberFormat ss:Format="&quot;₱&quot;#,##0.00"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/><Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/></Borders></Style>' . "\n");
            fwrite($out, ' <Style ss:ID="GrandTotalLabel"><Alignment ss:Horizontal="Left" ss:Vertical="Center"/><Font ss:Bold="1" ss:Size="11" ss:Color="#FFFFFF"/><Interior ss:Color="#059669" ss:Pattern="Solid"/><Borders><Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="2" ss:Color="#047857"/><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="2" ss:Color="#047857"/></Borders></Style>' . "\n");
            fwrite($out, ' <Style ss:ID="GrandTotalQty"><Alignment ss:Horizontal="Right" ss:Vertical="Center"/><Font ss:Bold="1" ss:Size="11" ss:Color="#FFFFFF"/><NumberFormat ss:Format="#,##0"/><Interior ss:Color="#059669" ss:Pattern="Solid"/><Borders><Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="2" ss:Color="#047857"/><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="2" ss:Color="#047857"/></Borders></Style>' . "\n");
            fwrite($out, ' <Style ss:ID="GrandTotalVal"><Alignment ss:Horizontal="Right" ss:Vertical="Center"/><Font ss:Bold="1" ss:Size="12" ss:Color="#FFFFFF"/><NumberFormat ss:Format="&quot;₱&quot;#,##0.00"/><Interior ss:Color="#059669" ss:Pattern="Solid"/><Borders><Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="2" ss:Color="#047857"/><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="2" ss:Color="#047857"/></Borders></Style>' . "\n");
            fwrite($out, ' <Style ss:ID="GrandTotalPercent"><Alignment ss:Horizontal="Right" ss:Vertical="Center"/><Font ss:Bold="1" ss:Size="11" ss:Color="#FFFFFF"/><Interior ss:Color="#059669" ss:Pattern="Solid"/><Borders><Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="2" ss:Color="#047857"/><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="2" ss:Color="#047857"/></Borders></Style>' . "\n");

            fwrite($out, '</Styles>' . "\n");

            // Worksheet with wide, auto-readable columns (Matching SaleController)
            fwrite($out, '<Worksheet ss:Name="Monthly Performance">' . "\n");
            fwrite($out, ' <Table>' . "\n");

            // Set generous, balanced column widths
            fwrite($out, '  <Column ss:Width="50"/>' . "\n");  // Rank
            fwrite($out, '  <Column ss:Width="130"/>' . "\n"); // Barcode / SKU
            fwrite($out, '  <Column ss:Width="230"/>' . "\n"); // Product Name
            fwrite($out, '  <Column ss:Width="140"/>' . "\n"); // Category
            fwrite($out, '  <Column ss:Width="100"/>' . "\n"); // Current Stock
            fwrite($out, '  <Column ss:Width="95"/>' . "\n");  // Units Sold
            fwrite($out, '  <Column ss:Width="115"/>' . "\n"); // Unit Price
            fwrite($out, '  <Column ss:Width="135"/>' . "\n"); // Total Revenue
            fwrite($out, '  <Column ss:Width="95"/>' . "\n");  // % of Sales

            // Title Banner
            fwrite($out, '  <Row ss:Height="24"><Cell ss:StyleID="Title"><Data ss:Type="String">SMARTSTOCK INVENTORY &amp; SALES MANAGEMENT SYSTEM</Data></Cell></Row>' . "\n");
            fwrite($out, '  <Row ss:Height="18"><Cell ss:StyleID="SubTitle"><Data ss:Type="String">Monthly Product Sales, Inventory Turnover &amp; Revenue Audit Report</Data></Cell></Row>' . "\n");
            fwrite($out, '  <Row ss:Height="18"><Cell ss:StyleID="MetaLabel"><Data ss:Type="String">Generated On:</Data></Cell><Cell ss:StyleID="MetaVal"><Data ss:Type="String">' . Carbon::now()->format('F d, Y h:i A') . '</Data></Cell></Row>' . "\n");
            fwrite($out, '  <Row ss:Height="18"><Cell ss:StyleID="MetaLabel"><Data ss:Type="String">Period Scope:</Data></Cell><Cell ss:StyleID="MetaVal"><Data ss:Type="String">' . htmlspecialchars($periodLabel, ENT_QUOTES, 'UTF-8') . '</Data></Cell></Row>' . "\n");
            fwrite($out, '  <Row ss:Height="18"><Cell ss:StyleID="MetaLabel"><Data ss:Type="String">Cashier:</Data></Cell><Cell ss:StyleID="MetaVal"><Data ss:Type="String">' . htmlspecialchars($cashierLabel, ENT_QUOTES, 'UTF-8') . '</Data></Cell></Row>' . "\n");
            fwrite($out, '  <Row ss:Height="10"></Row>' . "\n"); // Spacing row

            // Main Product Table Header Row
            fwrite($out, '  <Row ss:Height="26">' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Rank</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Barcode / SKU</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Product Name</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Category</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Current Stock</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Units Sold</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Unit Price</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Total Revenue</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">% of Sales</Data></Cell>' . "\n");
            fwrite($out, '  </Row>' . "\n");

            // Product Data Rows
            $rank = 1;
            foreach ($productRows as $row) {
                $pct = $totalRevenue > 0 ? (($row['revenue'] / $totalRevenue) * 100) : 0;
                fwrite($out, '  <Row ss:Height="20">' . "\n");
                fwrite($out, '   <Cell ss:StyleID="CellCenter"><Data ss:Type="Number">' . $rank++ . '</Data></Cell>' . "\n");
                fwrite($out, '   <Cell ss:StyleID="CellCode"><Data ss:Type="String">' . htmlspecialchars($row['barcode'], ENT_QUOTES, 'UTF-8') . '</Data></Cell>' . "\n");
                fwrite($out, '   <Cell ss:StyleID="CellLeft"><Data ss:Type="String">' . htmlspecialchars($row['name'], ENT_QUOTES, 'UTF-8') . '</Data></Cell>' . "\n");
                fwrite($out, '   <Cell ss:StyleID="CellLeft"><Data ss:Type="String">' . htmlspecialchars($row['category'], ENT_QUOTES, 'UTF-8') . '</Data></Cell>' . "\n");
                fwrite($out, '   <Cell ss:StyleID="CellQty"><Data ss:Type="Number">' . (int) $row['stock'] . '</Data></Cell>' . "\n");
                fwrite($out, '   <Cell ss:StyleID="CellQty"><Data ss:Type="Number">' . (int) $row['units_sold'] . '</Data></Cell>' . "\n");
                fwrite($out, '   <Cell ss:StyleID="CellCurrency"><Data ss:Type="Number">' . round($row['unit_price'], 2) . '</Data></Cell>' . "\n");
                fwrite($out, '   <Cell ss:StyleID="CellCurrencyBold"><Data ss:Type="Number">' . round($row['revenue'], 2) . '</Data></Cell>' . "\n");
                fwrite($out, '   <Cell ss:StyleID="CellPercent"><Data ss:Type="Number">' . round($pct, 2) . '</Data></Cell>' . "\n");
                fwrite($out, '  </Row>' . "\n");
            }

            // In-table Grand Total Summary Row
            fwrite($out, '  <Row ss:Height="24">' . "\n");
            fwrite($out, '   <Cell ss:MergeAcross="4" ss:StyleID="GrandTotalLabel"><Data ss:Type="String">GRAND TOTAL REVENUE</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="GrandTotalQty"><Data ss:Type="Number">' . $totalUnitsSold . '</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="GrandTotalLabel"><Data ss:Type="String"></Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="GrandTotalVal"><Data ss:Type="Number">' . round($totalRevenue, 2) . '</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="GrandTotalPercent"><Data ss:Type="String">100.0%</Data></Cell>' . "\n");
            fwrite($out, '  </Row>' . "\n");

            // Spacing
            fwrite($out, '  <Row ss:Height="12"></Row>' . "\n");

            // Executive Summary Audit & Totals Section (Matching SaleController layout)
            $topCatName = !empty($categoryStats) ? array_values($categoryStats)[0]['name'] : 'N/A';
            fwrite($out, '  <Row ss:Height="22"><Cell ss:StyleID="SumHeader" ss:MergeAcross="2"><Data ss:Type="String">SUMMARY REPORT AUDIT &amp; TOTALS</Data></Cell></Row>' . "\n");
            fwrite($out, '  <Row ss:Height="20"><Cell ss:StyleID="SumLabel" ss:MergeAcross="1"><Data ss:Type="String">Total Distinct Products Sold</Data></Cell><Cell ss:StyleID="SumVal"><Data ss:Type="Number">' . count($productRows) . '</Data></Cell></Row>' . "\n");
            fwrite($out, '  <Row ss:Height="20"><Cell ss:StyleID="SumLabel" ss:MergeAcross="1"><Data ss:Type="String">Total Units / Items Sold</Data></Cell><Cell ss:StyleID="SumVal"><Data ss:Type="Number">' . $totalUnitsSold . '</Data></Cell></Row>' . "\n");
            fwrite($out, '  <Row ss:Height="20"><Cell ss:StyleID="SumLabel" ss:MergeAcross="1"><Data ss:Type="String">Total Sales Transactions Recorded</Data></Cell><Cell ss:StyleID="SumVal"><Data ss:Type="Number">' . $totalTxns . '</Data></Cell></Row>' . "\n");
            fwrite($out, '  <Row ss:Height="20"><Cell ss:StyleID="SumLabel" ss:MergeAcross="1"><Data ss:Type="String">Average Order / Transaction Value</Data></Cell><Cell ss:StyleID="SumCurrency"><Data ss:Type="Number">' . round($avgTicket, 2) . '</Data></Cell></Row>' . "\n");
            fwrite($out, '  <Row ss:Height="20"><Cell ss:StyleID="SumLabel" ss:MergeAcross="1"><Data ss:Type="String">Top Performing Category</Data></Cell><Cell ss:StyleID="SumValText"><Data ss:Type="String">' . htmlspecialchars($topCatName, ENT_QUOTES, 'UTF-8') . '</Data></Cell></Row>' . "\n");
            fwrite($out, '  <Row ss:Height="20"><Cell ss:StyleID="SumLabel" ss:MergeAcross="1"><Data ss:Type="String">SLP Loyalty Points Awarded</Data></Cell><Cell ss:StyleID="SumVal"><Data ss:Type="Number">' . (int) ($loyalty['points_earned'] ?? 0) . '</Data></Cell></Row>' . "\n");
            fwrite($out, '  <Row ss:Height="20"><Cell ss:StyleID="SumLabel" ss:MergeAcross="1"><Data ss:Type="String">SLP Loyalty Points Redeemed</Data></Cell><Cell ss:StyleID="SumVal"><Data ss:Type="Number">' . (int) ($loyalty['points_redeemed'] ?? 0) . '</Data></Cell></Row>' . "\n");
            fwrite($out, '  <Row ss:Height="20"><Cell ss:StyleID="SumLabel" ss:MergeAcross="1"><Data ss:Type="String">SLP Store Credit Redeemed</Data></Cell><Cell ss:StyleID="SumCurrency"><Data ss:Type="Number">' . round((float) ($loyalty['credit_redeemed'] ?? 0), 2) . '</Data></Cell></Row>' . "\n");
            
            // Grand Total Banner
            fwrite($out, '  <Row ss:Height="26"><Cell ss:StyleID="GrandTotalLabel" ss:MergeAcross="1"><Data ss:Type="String">GRAND TOTAL SALES REVENUE</Data></Cell><Cell ss:StyleID="GrandTotalVal"><Data ss:Type="Number">' . round($totalRevenue, 2) . '</Data></Cell></Row>' . "\n");

            // Per-Cashier Audit Section (same grouped totals as the
            // combined Reports page: completed count, revenue, member vs
            // walk-in split and voids per cashier in scope)
            fwrite($out, '  <Row ss:Height="14"></Row>' . "\n");
            fwrite($out, '  <Row ss:Height="22"><Cell ss:StyleID="SumHeader" ss:MergeAcross="6"><Data ss:Type="String">PER-CASHIER AUDIT</Data></Cell></Row>' . "\n");
            fwrite($out, '  <Row ss:Height="25">' . "\n");
            fwrite($out, '   <Cell ss:MergeAcross="1" ss:StyleID="TableHeader"><Data ss:Type="String">Cashier</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Role</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Completed Sales</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Total Revenue</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Member Sales</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Walk-in Sales</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Voided Sales</Data></Cell>' . "\n");
            fwrite($out, '  </Row>' . "\n");

            $auditCompleted = 0;
            $auditRevenue = 0.0;
            $auditMember = 0;
            $auditVisitor = 0;
            $auditVoided = 0;
            foreach ($cashierAudit as $row) {
                $auditCompleted += $row['completed_count'];
                $auditRevenue += $row['total_revenue'];
                $auditMember += $row['member_count'];
                $auditVisitor += $row['visitor_count'];
                $auditVoided += $row['voided_count'];
                fwrite($out, '  <Row ss:Height="20">' . "\n");
                fwrite($out, '   <Cell ss:MergeAcross="1" ss:StyleID="CellLeft"><Data ss:Type="String">' . htmlspecialchars($row['cashier_name'], ENT_QUOTES, 'UTF-8') . '</Data></Cell>' . "\n");
                fwrite($out, '   <Cell ss:StyleID="CellLeft"><Data ss:Type="String">' . htmlspecialchars($row['cashier_role'], ENT_QUOTES, 'UTF-8') . '</Data></Cell>' . "\n");
                fwrite($out, '   <Cell ss:StyleID="CellQty"><Data ss:Type="Number">' . (int) $row['completed_count'] . '</Data></Cell>' . "\n");
                fwrite($out, '   <Cell ss:StyleID="CellCurrency"><Data ss:Type="Number">' . round($row['total_revenue'], 2) . '</Data></Cell>' . "\n");
                fwrite($out, '   <Cell ss:StyleID="CellQty"><Data ss:Type="Number">' . (int) $row['member_count'] . '</Data></Cell>' . "\n");
                fwrite($out, '   <Cell ss:StyleID="CellQty"><Data ss:Type="Number">' . (int) $row['visitor_count'] . '</Data></Cell>' . "\n");
                fwrite($out, '   <Cell ss:StyleID="CellQty"><Data ss:Type="Number">' . (int) $row['voided_count'] . '</Data></Cell>' . "\n");
                fwrite($out, '  </Row>' . "\n");
            }

            fwrite($out, '  <Row ss:Height="22">' . "\n");
            fwrite($out, '   <Cell ss:MergeAcross="1" ss:StyleID="GrandTotalLabel"><Data ss:Type="String">TOTAL</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="GrandTotalLabel"><Data ss:Type="String"></Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="GrandTotalQty"><Data ss:Type="Number">' . $auditCompleted . '</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="GrandTotalVal"><Data ss:Type="Number">' . round($auditRevenue, 2) . '</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="GrandTotalQty"><Data ss:Type="Number">' . $auditMember . '</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="GrandTotalQty"><Data ss:Type="Number">' . $auditVisitor . '</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="GrandTotalQty"><Data ss:Type="Number">' . $auditVoided . '</Data></Cell>' . "\n");
            fwrite($out, '  </Row>' . "\n");

            // Category Breakdown Section
            fwrite($out, '  <Row ss:Height="14"></Row>' . "\n");
            fwrite($out, '  <Row ss:Height="22"><Cell ss:StyleID="SumHeader" ss:MergeAcross="4"><Data ss:Type="String">SALES DISTRIBUTION BY CATEGORY</Data></Cell></Row>' . "\n");
            fwrite($out, '  <Row ss:Height="25">' . "\n");
            fwrite($out, '   <Cell ss:MergeAcross="1" ss:StyleID="TableHeader"><Data ss:Type="String">Category</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Active Products</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Units Sold</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Category Revenue</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Revenue Share</Data></Cell>' . "\n");
            fwrite($out, '  </Row>' . "\n");

            foreach ($categoryStats as $c) {
                $catPct = $totalRevenue > 0 ? (($c['revenue'] / $totalRevenue) * 100) : 0;
                fwrite($out, '  <Row ss:Height="20">' . "\n");
                fwrite($out, '   <Cell ss:MergeAcross="1" ss:StyleID="CellLeft"><Data ss:Type="String">' . htmlspecialchars($c['name'], ENT_QUOTES, 'UTF-8') . '</Data></Cell>' . "\n");
                fwrite($out, '   <Cell ss:StyleID="CellQty"><Data ss:Type="Number">' . (int) $c['products_count'] . '</Data></Cell>' . "\n");
                fwrite($out, '   <Cell ss:StyleID="CellQty"><Data ss:Type="Number">' . (int) $c['units_sold'] . '</Data></Cell>' . "\n");
                fwrite($out, '   <Cell ss:StyleID="CellCurrency"><Data ss:Type="Number">' . round($c['revenue'], 2) . '</Data></Cell>' . "\n");
                fwrite($out, '   <Cell ss:StyleID="CellPercent"><Data ss:Type="Number">' . round($catPct, 2) . '</Data></Cell>' . "\n");
                fwrite($out, '  </Row>' . "\n");
            }

            // Top SLP Member Participants Section
            fwrite($out, '  <Row ss:Height="14"></Row>' . "\n");
            fwrite($out, '  <Row ss:Height="22"><Cell ss:StyleID="SumHeader" ss:MergeAcross="5"><Data ss:Type="String">TOP SLP PARTICIPANT MEMBERS &amp; STORE CREDIT BALANCES</Data></Cell></Row>' . "\n");
            fwrite($out, '  <Row ss:Height="25">' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Rank</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">SLP ID</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Member Full Name</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Points Balance</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Available Credit</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Lifetime Points</Data></Cell>' . "\n");
            fwrite($out, '  </Row>' . "\n");

            $topMembers = $loyalty['top_members'] ?? [];
            $mRank = 1;
            if (count($topMembers) === 0) {
                fwrite($out, '  <Row ss:Height="20"><Cell ss:MergeAcross="5" ss:StyleID="CellCenter"><Data ss:Type="String">No SLP member loyalty activity recorded.</Data></Cell></Row>' . "\n");
            } else {
                foreach ($topMembers as $m) {
                    fwrite($out, '  <Row ss:Height="20">' . "\n");
                    fwrite($out, '   <Cell ss:StyleID="CellCenter"><Data ss:Type="Number">' . $mRank++ . '</Data></Cell>' . "\n");
                    fwrite($out, '   <Cell ss:StyleID="CellCode"><Data ss:Type="String">' . htmlspecialchars($m->slp_id ?: 'N/A', ENT_QUOTES, 'UTF-8') . '</Data></Cell>' . "\n");
                    fwrite($out, '   <Cell ss:StyleID="CellLeft"><Data ss:Type="String">' . htmlspecialchars($m->name, ENT_QUOTES, 'UTF-8') . '</Data></Cell>' . "\n");
                    fwrite($out, '   <Cell ss:StyleID="CellQty"><Data ss:Type="Number">' . (int) $m->points_balance . '</Data></Cell>' . "\n");
                    fwrite($out, '   <Cell ss:StyleID="CellCurrency"><Data ss:Type="Number">' . round((float) $m->credit_balance, 2) . '</Data></Cell>' . "\n");
                    fwrite($out, '   <Cell ss:StyleID="CellQty"><Data ss:Type="Number">' . (int) $m->total_points_earned . '</Data></Cell>' . "\n");
                    fwrite($out, '  </Row>' . "\n");
                }
            }

            fwrite($out, ' </Table>' . "\n");
            fwrite($out, '</Worksheet>' . "\n");
            fwrite($out, '</Workbook>' . "\n");

            fclose($out);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Complete multi-section CSV fallback export.
     */
    private function exportCsv($sales, string $period, string $periodLabel, string $dateSuffix, $startDate, $baseQuery, array $cashierAudit = [], string $cashierLabel = 'All Cashiers')
    {
        $filename = 'monthly_performance_report_' . $period . '_' . $dateSuffix . '.csv';
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $loyalty = $this->loyaltyMetrics($startDate)['loyalty'];
        $totalTxns = (int) (clone $baseQuery)->count();

        $callback = function () use ($sales, $periodLabel, $loyalty, $totalTxns, $cashierAudit, $cashierLabel) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF)); // UTF-8 BOM

            // 1. Header Banner
            fputcsv($file, ['SMARTSTOCK INVENTORY & SALES MANAGEMENT SYSTEM']);
            fputcsv($file, ['Executive Performance Report - ' . $periodLabel]);
            fputcsv($file, ['Generated On', date('Y-m-d H:i:s')]);
            fputcsv($file, ['Cashier', $cashierLabel]);
            fputcsv($file, []);

            // 2. Summary KPIs
            $totalRevenue = 0.0;
            $totalUnits = 0;
            foreach ($sales as $s) {
                if ($s->product) {
                    $totalRevenue += isset($s->revenue) ? (float) $s->revenue : $s->total_sold * $s->product->unit_price;
                    $totalUnits += $s->total_sold;
                }
            }

            fputcsv($file, ['=== EXECUTIVE SUMMARY ===']);
            fputcsv($file, ['Total Sales Revenue (₱)', number_format($totalRevenue, 2)]);
            fputcsv($file, ['Total Units Sold', $totalUnits]);
            fputcsv($file, ['Total Completed Transactions', $totalTxns]);
            fputcsv($file, ['Average Order Value (₱)', number_format($totalTxns > 0 ? ($totalRevenue / $totalTxns) : 0, 2)]);
            fputcsv($file, ['Total Loyalty Points Issued', $loyalty['points_earned'] ?? 0]);
            fputcsv($file, ['Total Points Redeemed', $loyalty['points_redeemed'] ?? 0]);
            fputcsv($file, ['Store Credit Value Redeemed (₱)', number_format($loyalty['credit_redeemed'] ?? 0, 2)]);
            fputcsv($file, []);

            // 2b. Per-Cashier Audit (same grouped totals as the combined
            // Reports page: completed count, revenue, member vs walk-in
            // split and voids per cashier in scope)
            fputcsv($file, ['=== PER-CASHIER AUDIT ===']);
            fputcsv($file, ['Cashier', 'Role', 'Completed Sales', 'Total Revenue (₱)', 'Member Sales', 'Walk-in Sales', 'Voided Sales']);
            $auditCompleted = 0;
            $auditRevenue = 0.0;
            $auditMember = 0;
            $auditVisitor = 0;
            $auditVoided = 0;
            foreach ($cashierAudit as $row) {
                fputcsv($file, [
                    $row['cashier_name'],
                    $row['cashier_role'],
                    $row['completed_count'],
                    number_format($row['total_revenue'], 2),
                    $row['member_count'],
                    $row['visitor_count'],
                    $row['voided_count'],
                ]);
                $auditCompleted += $row['completed_count'];
                $auditRevenue += $row['total_revenue'];
                $auditMember += $row['member_count'];
                $auditVisitor += $row['visitor_count'];
                $auditVoided += $row['voided_count'];
            }
            fputcsv($file, ['TOTAL', '', $auditCompleted, number_format($auditRevenue, 2), $auditMember, $auditVisitor, $auditVoided]);
            fputcsv($file, []);

            // 3. Detailed Product Performance
            fputcsv($file, ['=== PRODUCT SALES BREAKDOWN ===']);
            fputcsv($file, ['Rank', 'Barcode', 'Product Name', 'Category', 'Current Stock', 'Units Sold', 'Unit Price (₱)', 'Total Revenue (₱)', '% of Sales']);

            $rank = 1;
            foreach ($sales as $item) {
                if ($item->product) {
                    $rev = isset($item->revenue) ? (float) $item->revenue : $item->total_sold * $item->product->unit_price;
                    $pct = $totalRevenue > 0 ? (($rev / $totalRevenue) * 100) : 0;
                    fputcsv($file, [
                        $rank++,
                        $item->product->barcode ?: 'N/A',
                        $item->product->name,
                        $item->product->category->name ?? 'N/A',
                        $item->product->quantity ?? 0,
                        $item->total_sold,
                        number_format($item->product->unit_price, 2),
                        number_format($rev, 2),
                        number_format($pct, 1) . '%',
                    ]);
                }
            }
            fputcsv($file, ['GRAND TOTAL', '', '', '', '', $totalUnits, '', number_format($totalRevenue, 2), '100.0%']);
            fputcsv($file, []);

            // 4. SLP Member Loyalty Leaders
            fputcsv($file, ['=== TOP SLP PARTICIPANT MEMBERS ===']);
            fputcsv($file, ['Rank', 'SLP ID', 'Member Full Name', 'Active Points Balance', 'Available Store Credit (₱)', 'Lifetime Points Earned']);
            $mRank = 1;
            foreach ($loyalty['top_members'] ?? [] as $m) {
                fputcsv($file, [
                    $mRank++,
                    $m->slp_id ?: 'N/A',
                    $m->name,
                    $m->points_balance,
                    number_format($m->credit_balance, 2),
                    $m->total_points_earned,
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}