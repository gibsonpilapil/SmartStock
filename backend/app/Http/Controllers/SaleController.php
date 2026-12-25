<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\SaleItem;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SaleController extends Controller
{
    /**
     * Build filtered query for sales history based on request parameters.
     */
    private function buildFilteredQuery(Request $request): Builder
    {
        $query = Sale::query()->with(['items.product', 'user', 'member']);

        // 1. Text Search across invoice, customer, cashier, and member
        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('invoice_no', 'like', "%{$search}%")
                  ->orWhere('customer_name', 'like', "%{$search}%")
                  ->orWhere('payment_reference', 'like', "%{$search}%")
                  ->orWhereHas('user', function ($uq) use ($search) {
                      $uq->where('name', 'like', "%{$search}%");
                  })
                  ->orWhereHas('member', function ($mq) use ($search) {
                      $mq->where('name', 'like', "%{$search}%")
                         ->orWhere('slp_id', 'like', "%{$search}%")
                         ->orWhere('barcode', 'like', "%{$search}%")
                         ->orWhere('contact_number', 'like', "%{$search}%");
                  });
            });
        }

        // 2. Customer Type Filter (SLP Member vs Visitor / Walk-in)
        if ($request->filled('customer_type')) {
            $type = $request->input('customer_type');
            if ($type === 'member') {
                $query->whereNotNull('member_id');
            } elseif ($type === 'visitor') {
                $query->whereNull('member_id');
            }
        }

        // 3. Payment Method Filter
        if ($request->filled('payment_method')) {
            $query->where('payment_method', $request->input('payment_method'));
        }

        // 4. Sale Status Filter
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        // 5. Date & Period Filtering
        $period = $request->input('period', '');

        if ($period === 'today') {
            $start = Carbon::today()->startOfDay();
            $end = Carbon::today()->endOfDay();
            $query->whereBetween('created_at', [$start, $end]);
        } elseif ($period === 'this_week') {
            $start = Carbon::now()->startOfWeek()->startOfDay();
            $end = Carbon::now()->endOfWeek()->endOfDay();
            $query->whereBetween('created_at', [$start, $end]);
        } elseif ($period === 'this_month') {
            $start = Carbon::now()->startOfMonth()->startOfDay();
            $end = Carbon::now()->endOfMonth()->endOfDay();
            $query->whereBetween('created_at', [$start, $end]);
        } elseif ($period === 'single_day' && $request->filled('selected_date')) {
            $date = Carbon::parse($request->input('selected_date'));
            $query->whereBetween('created_at', [$date->copy()->startOfDay(), $date->copy()->endOfDay()]);
        } elseif ($period === 'custom' || (!$period && ($request->filled('start_date') || $request->filled('end_date')))) {
            if ($request->filled('start_date')) {
                $start = Carbon::parse($request->input('start_date'))->startOfDay();
                $query->where('created_at', '>=', $start);
            }
            if ($request->filled('end_date')) {
                $end = Carbon::parse($request->input('end_date'))->endOfDay();
                $query->where('created_at', '<=', $end);
            }
        } elseif ($request->filled('selected_date')) {
            $date = Carbon::parse($request->input('selected_date'));
            $query->whereBetween('created_at', [$date->copy()->startOfDay(), $date->copy()->endOfDay()]);
        }

        // 6. Cashier audit filter + store scoping. Sales History now lives
        // inside the combined Reports page, but this builder is still used
        // by the sales export, so the same separation applies here:
        // - Cashier/Staff viewers only ever see their own sales.
        // - A Manager only sees sales rung up by their own store's users.
        // - Admin sees all stores, and may filter by ?cashier_id=.
        $viewerRole = session('user_role');
        $viewerId = session('user_id') ? (int) session('user_id') : null;

        if ($viewerId && in_array($viewerRole, ['Cashier', 'Staff'])) {
            $query->where('user_id', $viewerId);
        } else {
            if ($viewerId && $viewerRole === 'Manager') {
                $query->whereHas('user', function ($uq) use ($viewerId) {
                    $uq->where('id', $viewerId)->orWhere('created_by', $viewerId);
                });
            }

            if ($request->filled('cashier_id')) {
                $query->where('user_id', (int) $request->input('cashier_id'));
            }
        }

        return $query->latest('id');
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        // Sales History is combined into the Reports page (capstone adviser
        // feedback: no separate tabs). Keep /sales working as a redirect so
        // existing links and bookmarks land on the combined page with
        // their filters intact.
        return redirect()->route('reports.index', $request->query());
    }

    public function export(Request $request)
    {
        $query = $this->buildFilteredQuery($request);
        $sales = $query->with(['items.product', 'user', 'member'])->get();

        $period = $request->input('period', '');
        $dateSuffix = date('Y-m-d');

        if ($period === 'today') {
            $dateSuffix = 'today_' . date('Y-m-d');
        } elseif ($period === 'this_month') {
            $dateSuffix = 'month_' . date('Y-m');
        } elseif ($period === 'single_day' && $request->filled('selected_date')) {
            $dateSuffix = 'day_' . $request->input('selected_date');
        } elseif ($request->filled('start_date') && $request->filled('end_date')) {
            $dateSuffix = $request->input('start_date') . '_to_' . $request->input('end_date');
        }

        $format = strtolower($request->input('format', 'excel'));

        if ($format === 'csv') {
            return $this->exportCsv($sales, $request, $period, $dateSuffix);
        }

        return $this->exportExcelXml($sales, $request, $period, $dateSuffix);
    }

    /**
     * Generate structured Excel SpreadsheetML XML with custom column widths, styles, and currency formats.
     */
    private function exportExcelXml($sales, Request $request, string $period, string $dateSuffix)
    {
        $filename = 'sales_report_' . $dateSuffix . '.xls';

        $periodLabel = match ($period) {
            'today' => 'Today (' . Carbon::today()->format('Y-m-d') . ')',
            'this_week' => 'This Week (' . Carbon::now()->startOfWeek()->format('Y-m-d') . ' to ' . Carbon::now()->endOfWeek()->format('Y-m-d') . ')',
            'this_month' => 'This Month (' . Carbon::now()->format('F Y') . ')',
            'single_day' => 'Single Day: ' . ($request->input('selected_date') ?: 'N/A'),
            'custom' => 'Custom Range: ' . ($request->input('start_date') ?: 'Start') . ' to ' . ($request->input('end_date') ?: 'End'),
            default => 'All Records',
        };

        // Accumulator totals
        $totalInvoices = 0;
        $completedInvoices = 0;
        $voidedInvoices = 0;
        $totalQuantitySold = 0;
        $grandSubtotal = 0.0;
        $grandDiscount = 0.0;
        $grandTotalSales = 0.0;
        $memberCount = 0;
        $memberTotalSales = 0.0;
        $visitorCount = 0;
        $visitorTotalSales = 0.0;

        $headers = [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        $callback = function () use ($sales, $periodLabel, &$totalInvoices, &$completedInvoices, &$voidedInvoices, &$totalQuantitySold, &$grandSubtotal, &$grandDiscount, &$grandTotalSales, &$memberCount, &$memberTotalSales, &$visitorCount, &$visitorTotalSales) {
            $out = fopen('php://output', 'w');

            // XML Header
            fwrite($out, '<?xml version="1.0" encoding="UTF-8"?>' . "\n");
            fwrite($out, '<?mso-application progid="Excel.Sheet"?>' . "\n");
            fwrite($out, '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"' . "\n");
            fwrite($out, ' xmlns:o="urn:schemas-microsoft-com:office:office"' . "\n");
            fwrite($out, ' xmlns:x="urn:schemas-microsoft-com:office:excel"' . "\n");
            fwrite($out, ' xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"' . "\n");
            fwrite($out, ' xmlns:html="http://www.w3.org/TR/REC-html40">' . "\n");

            // Define Styles with explicit fonts, backgrounds, borders, and number formats
            fwrite($out, '<Styles>' . "\n");
            
            // Default
            fwrite($out, ' <Style ss:ID="Default" ss:Name="Normal"><Alignment ss:Vertical="Center"/><Font ss:FontName="Segoe UI" ss:Size="10" ss:Color="#1F2937"/></Style>' . "\n");
            
            // Title Header Banner
            fwrite($out, ' <Style ss:ID="Title"><Alignment ss:Horizontal="Left" ss:Vertical="Center"/><Font ss:FontName="Segoe UI" ss:Size="14" ss:Bold="1" ss:Color="#1E3A8A"/></Style>' . "\n");
            fwrite($out, ' <Style ss:ID="SubTitle"><Alignment ss:Horizontal="Left" ss:Vertical="Center"/><Font ss:FontName="Segoe UI" ss:Size="10" ss:Italic="1" ss:Color="#4B5563"/></Style>' . "\n");
            fwrite($out, ' <Style ss:ID="MetaLabel"><Alignment ss:Horizontal="Left" ss:Vertical="Center"/><Font ss:FontName="Segoe UI" ss:Size="10" ss:Bold="1" ss:Color="#374151"/></Style>' . "\n");
            fwrite($out, ' <Style ss:ID="MetaVal"><Alignment ss:Horizontal="Left" ss:Vertical="Center"/><Font ss:FontName="Segoe UI" ss:Size="10" ss:Color="#111827"/></Style>' . "\n");

            // Table Header Row Style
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
            fwrite($out, ' <Style ss:ID="CellMember"><Alignment ss:Horizontal="Center" ss:Vertical="Center"/><Font ss:Bold="1" ss:Color="#059669"/><Interior ss:Color="#ECFDF5" ss:Pattern="Solid"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/><Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/></Borders></Style>' . "\n");
            fwrite($out, ' <Style ss:ID="CellVisitor"><Alignment ss:Horizontal="Center" ss:Vertical="Center"/><Font ss:Color="#4B5563"/><Interior ss:Color="#F8FAFC" ss:Pattern="Solid"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/><Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/></Borders></Style>' . "\n");
            
            // Currency & Number Formatting
            fwrite($out, ' <Style ss:ID="CellCurrency"><Alignment ss:Horizontal="Right" ss:Vertical="Center"/><NumberFormat ss:Format="&quot;₱&quot;#,##0.00"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/><Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/></Borders></Style>' . "\n");
            fwrite($out, ' <Style ss:ID="CellCurrencyBold"><Alignment ss:Horizontal="Right" ss:Vertical="Center"/><Font ss:Bold="1" ss:Color="#111827"/><NumberFormat ss:Format="&quot;₱&quot;#,##0.00"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/><Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/></Borders></Style>' . "\n");
            fwrite($out, ' <Style ss:ID="CellQty"><Alignment ss:Horizontal="Right" ss:Vertical="Center"/><NumberFormat ss:Format="#,##0"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/><Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/></Borders></Style>' . "\n");

            // Summary Section Styles
            fwrite($out, ' <Style ss:ID="SumHeader"><Alignment ss:Horizontal="Left" ss:Vertical="Center"/><Font ss:Bold="1" ss:Size="11" ss:Color="#FFFFFF"/><Interior ss:Color="#1E3A8A" ss:Pattern="Solid"/></Style>' . "\n");
            fwrite($out, ' <Style ss:ID="SumLabel"><Alignment ss:Horizontal="Left" ss:Vertical="Center"/><Font ss:Bold="1" ss:Color="#374151"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/><Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/></Borders></Style>' . "\n");
            fwrite($out, ' <Style ss:ID="SumVal"><Alignment ss:Horizontal="Right" ss:Vertical="Center"/><Font ss:Bold="1" ss:Color="#111827"/><NumberFormat ss:Format="#,##0"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/><Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/></Borders></Style>' . "\n");
            fwrite($out, ' <Style ss:ID="SumCurrency"><Alignment ss:Horizontal="Right" ss:Vertical="Center"/><Font ss:Bold="1" ss:Color="#111827"/><NumberFormat ss:Format="&quot;₱&quot;#,##0.00"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/><Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/></Borders></Style>' . "\n");
            fwrite($out, ' <Style ss:ID="GrandTotalLabel"><Alignment ss:Horizontal="Left" ss:Vertical="Center"/><Font ss:Bold="1" ss:Size="11" ss:Color="#FFFFFF"/><Interior ss:Color="#059669" ss:Pattern="Solid"/><Borders><Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="2" ss:Color="#047857"/><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="2" ss:Color="#047857"/></Borders></Style>' . "\n");
            fwrite($out, ' <Style ss:ID="GrandTotalVal"><Alignment ss:Horizontal="Right" ss:Vertical="Center"/><Font ss:Bold="1" ss:Size="12" ss:Color="#FFFFFF"/><NumberFormat ss:Format="&quot;₱&quot;#,##0.00"/><Interior ss:Color="#059669" ss:Pattern="Solid"/><Borders><Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="2" ss:Color="#047857"/><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="2" ss:Color="#047857"/></Borders></Style>' . "\n");

            fwrite($out, '</Styles>' . "\n");

            // Worksheet with wide, auto-readable columns
            fwrite($out, '<Worksheet ss:Name="Sales Report">' . "\n");
            fwrite($out, ' <Table>' . "\n");

            // Auto-fitted column widths
            fwrite($out, '  <Column ss:Width="130"/>' . "\n"); // Invoice #
            fwrite($out, '  <Column ss:Width="135"/>' . "\n"); // Date & Time
            fwrite($out, '  <Column ss:Width="130"/>' . "\n"); // Cashier
            fwrite($out, '  <Column ss:Width="110"/>' . "\n"); // Customer Type
            fwrite($out, '  <Column ss:Width="175"/>' . "\n"); // Customer / Member Name
            fwrite($out, '  <Column ss:Width="115"/>' . "\n"); // SLP ID
            fwrite($out, '  <Column ss:Width="105"/>' . "\n"); // Payment Method
            fwrite($out, '  <Column ss:Width="125"/>' . "\n"); // Reference
            fwrite($out, '  <Column ss:Width="75"/>' . "\n");  // Items Qty
            fwrite($out, '  <Column ss:Width="105"/>' . "\n"); // Subtotal
            fwrite($out, '  <Column ss:Width="95"/>' . "\n");  // Discount
            fwrite($out, '  <Column ss:Width="95"/>' . "\n");  // Discount Type
            fwrite($out, '  <Column ss:Width="115"/>' . "\n"); // Total Amount
            fwrite($out, '  <Column ss:Width="105"/>' . "\n"); // Tendered
            fwrite($out, '  <Column ss:Width="95"/>' . "\n");  // Change
            fwrite($out, '  <Column ss:Width="95"/>' . "\n");  // Status

            // Title Banner
            fwrite($out, '  <Row ss:Height="24"><Cell ss:StyleID="Title"><Data ss:Type="String">SMARTSTOCK INVENTORY &amp; SALES MANAGEMENT SYSTEM</Data></Cell></Row>' . "\n");
            fwrite($out, '  <Row ss:Height="18"><Cell ss:StyleID="SubTitle"><Data ss:Type="String">POS Sales Transaction &amp; Revenue Audit Report</Data></Cell></Row>' . "\n");
            fwrite($out, '  <Row ss:Height="18"><Cell ss:StyleID="MetaLabel"><Data ss:Type="String">Generated On:</Data></Cell><Cell ss:StyleID="MetaVal"><Data ss:Type="String">' . Carbon::now()->format('F d, Y h:i A') . '</Data></Cell></Row>' . "\n");
            fwrite($out, '  <Row ss:Height="18"><Cell ss:StyleID="MetaLabel"><Data ss:Type="String">Period Scope:</Data></Cell><Cell ss:StyleID="MetaVal"><Data ss:Type="String">' . htmlspecialchars($periodLabel, ENT_QUOTES, 'UTF-8') . '</Data></Cell></Row>' . "\n");
            fwrite($out, '  <Row ss:Height="10"></Row>' . "\n"); // Spacing row

            // Table Header Row
            fwrite($out, '  <Row ss:Height="26">' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Invoice #</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Date &amp; Time</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Cashier / Staff</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Customer Type</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Customer / Member Name</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">SLP Member ID</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Payment Method</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Payment Ref #</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Items (Qty)</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Subtotal</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Discount</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Discount Type</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Total Amount</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Amount Tendered</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Change</Data></Cell>' . "\n");
            fwrite($out, '   <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Status</Data></Cell>' . "\n");
            fwrite($out, '  </Row>' . "\n");

            // Loop records
            foreach ($sales as $sale) {
                $totalInvoices++;
                $isCompleted = ($sale->status === 'completed');
                $isMember = !is_null($sale->member_id);

                $itemQtyCount = 0;
                if ($sale->items) {
                    foreach ($sale->items as $item) {
                        $itemQtyCount += (int) $item->quantity;
                    }
                }

                $customerTypeLabel = $isMember ? 'SLP Member' : 'Visitor';
                $customerDisplayName = $isMember
                    ? ($sale->member->name ?? $sale->customer_name ?? 'SLP Member')
                    : ($sale->customer_name ?: 'Walk-in Customer');
                $slpMemberId = $isMember ? ($sale->member->slp_id ?? $sale->member->barcode ?? 'N/A') : 'N/A';

                $subtotal = (float) ($sale->subtotal ?? $sale->total_amount);
                $discount = (float) ($sale->discount_amount ?? 0);
                $total = (float) $sale->total_amount;
                $tendered = (float) ($sale->amount_tendered ?? $total);
                $change = (float) ($sale->change_amount ?? 0);

                if ($isCompleted) {
                    $completedInvoices++;
                    $totalQuantitySold += $itemQtyCount;
                    $grandSubtotal += $subtotal;
                    $grandDiscount += $discount;
                    $grandTotalSales += $total;

                    if ($isMember) {
                        $memberCount++;
                        $memberTotalSales += $total;
                    } else {
                        $visitorCount++;
                        $visitorTotalSales += $total;
                    }
                } else {
                    $voidedInvoices++;
                }

                $memberStyle = $isMember ? 'CellMember' : 'CellVisitor';

                fwrite($out, '  <Row ss:Height="20">' . "\n");
                fwrite($out, '   <Cell ss:StyleID="CellCode"><Data ss:Type="String">' . htmlspecialchars($sale->invoice_no, ENT_QUOTES, 'UTF-8') . '</Data></Cell>' . "\n");
                fwrite($out, '   <Cell ss:StyleID="CellCenter"><Data ss:Type="String">' . ($sale->created_at ? $sale->created_at->format('Y-m-d H:i:s') : 'N/A') . '</Data></Cell>' . "\n");
                fwrite($out, '   <Cell ss:StyleID="CellLeft"><Data ss:Type="String">' . htmlspecialchars($sale->user->name ?? 'Staff', ENT_QUOTES, 'UTF-8') . '</Data></Cell>' . "\n");
                fwrite($out, '   <Cell ss:StyleID="' . $memberStyle . '"><Data ss:Type="String">' . $customerTypeLabel . '</Data></Cell>' . "\n");
                fwrite($out, '   <Cell ss:StyleID="CellLeft"><Data ss:Type="String">' . htmlspecialchars($customerDisplayName, ENT_QUOTES, 'UTF-8') . '</Data></Cell>' . "\n");
                fwrite($out, '   <Cell ss:StyleID="CellCenter"><Data ss:Type="String">' . htmlspecialchars($slpMemberId, ENT_QUOTES, 'UTF-8') . '</Data></Cell>' . "\n");
                fwrite($out, '   <Cell ss:StyleID="CellCenter"><Data ss:Type="String">' . strtoupper($sale->payment_method ?? 'CASH') . '</Data></Cell>' . "\n");
                fwrite($out, '   <Cell ss:StyleID="CellCenter"><Data ss:Type="String">' . htmlspecialchars($sale->payment_reference ?: 'N/A', ENT_QUOTES, 'UTF-8') . '</Data></Cell>' . "\n");
                fwrite($out, '   <Cell ss:StyleID="CellQty"><Data ss:Type="Number">' . $itemQtyCount . '</Data></Cell>' . "\n");
                fwrite($out, '   <Cell ss:StyleID="CellCurrency"><Data ss:Type="Number">' . $subtotal . '</Data></Cell>' . "\n");
                fwrite($out, '   <Cell ss:StyleID="CellCurrency"><Data ss:Type="Number">' . $discount . '</Data></Cell>' . "\n");
                fwrite($out, '   <Cell ss:StyleID="CellCenter"><Data ss:Type="String">' . htmlspecialchars($sale->discount_type ?: 'None', ENT_QUOTES, 'UTF-8') . '</Data></Cell>' . "\n");
                fwrite($out, '   <Cell ss:StyleID="CellCurrencyBold"><Data ss:Type="Number">' . $total . '</Data></Cell>' . "\n");
                fwrite($out, '   <Cell ss:StyleID="CellCurrency"><Data ss:Type="Number">' . $tendered . '</Data></Cell>' . "\n");
                fwrite($out, '   <Cell ss:StyleID="CellCurrency"><Data ss:Type="Number">' . $change . '</Data></Cell>' . "\n");
                fwrite($out, '   <Cell ss:StyleID="CellCenter"><Data ss:Type="String">' . strtoupper($sale->status ?? 'COMPLETED') . '</Data></Cell>' . "\n");
                fwrite($out, '  </Row>' . "\n");
            }

            // Summary Section
            fwrite($out, '  <Row ss:Height="12"></Row>' . "\n"); // spacing
            fwrite($out, '  <Row ss:Height="22"><Cell ss:StyleID="SumHeader" ss:MergeAcross="2"><Data ss:Type="String">SUMMARY REPORT AUDIT &amp; TOTALS</Data></Cell></Row>' . "\n");
            
            fwrite($out, '  <Row ss:Height="20"><Cell ss:StyleID="SumLabel" ss:MergeAcross="1"><Data ss:Type="String">Total Invoices Recorded</Data></Cell><Cell ss:StyleID="SumVal"><Data ss:Type="Number">' . $totalInvoices . '</Data></Cell></Row>' . "\n");
            fwrite($out, '  <Row ss:Height="20"><Cell ss:StyleID="SumLabel" ss:MergeAcross="1"><Data ss:Type="String">Completed Invoices</Data></Cell><Cell ss:StyleID="SumVal"><Data ss:Type="Number">' . $completedInvoices . '</Data></Cell></Row>' . "\n");
            fwrite($out, '  <Row ss:Height="20"><Cell ss:StyleID="SumLabel" ss:MergeAcross="1"><Data ss:Type="String">Voided / Cancelled Invoices</Data></Cell><Cell ss:StyleID="SumVal"><Data ss:Type="Number">' . $voidedInvoices . '</Data></Cell></Row>' . "\n");
            fwrite($out, '  <Row ss:Height="20"><Cell ss:StyleID="SumLabel" ss:MergeAcross="1"><Data ss:Type="String">Total Units / Items Sold</Data></Cell><Cell ss:StyleID="SumVal"><Data ss:Type="Number">' . $totalQuantitySold . '</Data></Cell></Row>' . "\n");
            fwrite($out, '  <Row ss:Height="20"><Cell ss:StyleID="SumLabel" ss:MergeAcross="1"><Data ss:Type="String">Total Gross Subtotal</Data></Cell><Cell ss:StyleID="SumCurrency"><Data ss:Type="Number">' . $grandSubtotal . '</Data></Cell></Row>' . "\n");
            fwrite($out, '  <Row ss:Height="20"><Cell ss:StyleID="SumLabel" ss:MergeAcross="1"><Data ss:Type="String">Total Discounts Granted</Data></Cell><Cell ss:StyleID="SumCurrency"><Data ss:Type="Number">' . $grandDiscount . '</Data></Cell></Row>' . "\n");
            fwrite($out, '  <Row ss:Height="20"><Cell ss:StyleID="SumLabel" ss:MergeAcross="1"><Data ss:Type="String">SLP Member Invoices</Data></Cell><Cell ss:StyleID="SumVal"><Data ss:Type="Number">' . $memberCount . '</Data></Cell></Row>' . "\n");
            fwrite($out, '  <Row ss:Height="20"><Cell ss:StyleID="SumLabel" ss:MergeAcross="1"><Data ss:Type="String">SLP Member Total Sales</Data></Cell><Cell ss:StyleID="SumCurrency"><Data ss:Type="Number">' . $memberTotalSales . '</Data></Cell></Row>' . "\n");
            fwrite($out, '  <Row ss:Height="20"><Cell ss:StyleID="SumLabel" ss:MergeAcross="1"><Data ss:Type="String">Visitor / Walk-in Invoices</Data></Cell><Cell ss:StyleID="SumVal"><Data ss:Type="Number">' . $visitorCount . '</Data></Cell></Row>' . "\n");
            fwrite($out, '  <Row ss:Height="20"><Cell ss:StyleID="SumLabel" ss:MergeAcross="1"><Data ss:Type="String">Visitor / Walk-in Total Sales</Data></Cell><Cell ss:StyleID="SumCurrency"><Data ss:Type="Number">' . $visitorTotalSales . '</Data></Cell></Row>' . "\n");
            
            // Grand Total Banner
            fwrite($out, '  <Row ss:Height="26"><Cell ss:StyleID="GrandTotalLabel" ss:MergeAcross="1"><Data ss:Type="String">GRAND TOTAL SALES REVENUE</Data></Cell><Cell ss:StyleID="GrandTotalVal"><Data ss:Type="Number">' . $grandTotalSales . '</Data></Cell></Row>' . "\n");

            fwrite($out, ' </Table>' . "\n");
            fwrite($out, '</Worksheet>' . "\n");
            fwrite($out, '</Workbook>' . "\n");

            fclose($out);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Generate raw CSV export fallback.
     */
    private function exportCsv($sales, Request $request, string $period, string $dateSuffix)
    {
        $filename = 'sales_history_' . $dateSuffix . '.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        $callback = function () use ($sales, $request, $period) {
            $file = fopen('php://output', 'w');

            // UTF-8 BOM
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($file, ['SMARTSTOCK INVENTORY & SALES MANAGEMENT SYSTEM']);
            fputcsv($file, ['POS SALES TRANSACTION REPORT']);
            fputcsv($file, ['Generated On', Carbon::now()->format('Y-m-d H:i:s')]);
            
            $periodLabel = match ($period) {
                'today' => 'Today (' . Carbon::today()->format('Y-m-d') . ')',
                'this_week' => 'This Week (' . Carbon::now()->startOfWeek()->format('Y-m-d') . ' to ' . Carbon::now()->endOfWeek()->format('Y-m-d') . ')',
                'this_month' => 'This Month (' . Carbon::now()->format('F Y') . ')',
                'single_day' => 'Single Day: ' . ($request->input('selected_date') ?: 'N/A'),
                'custom' => 'Custom Range: ' . ($request->input('start_date') ?: 'Start') . ' to ' . ($request->input('end_date') ?: 'End'),
                default => 'All Records',
            };
            fputcsv($file, ['Period Filter', $periodLabel]);
            fputcsv($file, []);

            fputcsv($file, [
                'Invoice #',
                'Date & Time',
                'Cashier / Staff',
                'Customer Type',
                'Customer / Member Name',
                'SLP Member ID',
                'Payment Method',
                'Payment Reference',
                'Total Items (Qty)',
                'Subtotal (₱)',
                'Discount (₱)',
                'Discount Type',
                'Total Amount (₱)',
                'Amount Tendered (₱)',
                'Change Amount (₱)',
                'Status',
            ]);

            $totalInvoices = 0;
            $completedInvoices = 0;
            $voidedInvoices = 0;
            $totalQuantitySold = 0;
            $grandSubtotal = 0.0;
            $grandDiscount = 0.0;
            $grandTotalSales = 0.0;
            $memberCount = 0;
            $memberTotalSales = 0.0;
            $visitorCount = 0;
            $visitorTotalSales = 0.0;

            foreach ($sales as $sale) {
                $totalInvoices++;
                $isCompleted = ($sale->status === 'completed');
                $isMember = !is_null($sale->member_id);

                $itemQtyCount = 0;
                if ($sale->items) {
                    foreach ($sale->items as $item) {
                        $itemQtyCount += (int) $item->quantity;
                    }
                }

                $customerTypeLabel = $isMember ? 'SLP Member' : 'Visitor / Walk-in';
                $customerDisplayName = $isMember
                    ? ($sale->member->name ?? $sale->customer_name ?? 'SLP Member')
                    : ($sale->customer_name ?: 'Walk-in Customer');
                $slpMemberId = $isMember ? ($sale->member->slp_id ?? $sale->member->barcode ?? 'N/A') : 'N/A';

                $subtotal = (float) ($sale->subtotal ?? $sale->total_amount);
                $discount = (float) ($sale->discount_amount ?? 0);
                $total = (float) $sale->total_amount;
                $tendered = (float) ($sale->amount_tendered ?? $total);
                $change = (float) ($sale->change_amount ?? 0);

                if ($isCompleted) {
                    $completedInvoices++;
                    $totalQuantitySold += $itemQtyCount;
                    $grandSubtotal += $subtotal;
                    $grandDiscount += $discount;
                    $grandTotalSales += $total;

                    if ($isMember) {
                        $memberCount++;
                        $memberTotalSales += $total;
                    } else {
                        $visitorCount++;
                        $visitorTotalSales += $total;
                    }
                } else {
                    $voidedInvoices++;
                }

                fputcsv($file, [
                    $sale->invoice_no,
                    $sale->created_at ? $sale->created_at->format('Y-m-d H:i:s') : 'N/A',
                    $sale->user->name ?? 'Staff',
                    $customerTypeLabel,
                    $customerDisplayName,
                    $slpMemberId,
                    strtoupper($sale->payment_method ?? 'CASH'),
                    $sale->payment_reference ?: 'N/A',
                    $itemQtyCount,
                    number_format($subtotal, 2, '.', ''),
                    number_format($discount, 2, '.', ''),
                    $sale->discount_type ?: 'none',
                    number_format($total, 2, '.', ''),
                    number_format($tendered, 2, '.', ''),
                    number_format($change, 2, '.', ''),
                    strtoupper($sale->status ?? 'COMPLETED'),
                ]);
            }

            fputcsv($file, []);
            fputcsv($file, ['================ SUMMARY REPORT CALCULATIONS ================']);
            fputcsv($file, ['Total Invoices Recorded', $totalInvoices]);
            fputcsv($file, ['Completed Invoices', $completedInvoices]);
            fputcsv($file, ['Voided / Cancelled Invoices', $voidedInvoices]);
            fputcsv($file, ['Total Units / Items Sold', $totalQuantitySold]);
            fputcsv($file, ['Total Gross Subtotal (₱)', number_format($grandSubtotal, 2, '.', '')]);
            fputcsv($file, ['Total Discounts Granted (₱)', number_format($grandDiscount, 2, '.', '')]);
            fputcsv($file, ['SLP Member Invoices Count', $memberCount]);
            fputcsv($file, ['SLP Member Total Sales (₱)', number_format($memberTotalSales, 2, '.', '')]);
            fputcsv($file, ['Visitor / Walk-in Invoices Count', $visitorCount]);
            fputcsv($file, ['Visitor / Walk-in Total Sales (₱)', number_format($visitorTotalSales, 2, '.', '')]);
            fputcsv($file, ['------------------------------------------------------------']);
            fputcsv($file, ['GRAND TOTAL SALES REVENUE (₱)', number_format($grandTotalSales, 2, '.', '')]);
            fputcsv($file, ['============================================================']);

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Show detailed sale receipt modal / page.
     */
    public function show(Sale $sale)
    {
        // Tenant scoping: a Manager only sees sales rung up in their own
        // store. 404 (not 403) so other stores' sale ids are not confirmed
        // to exist — same convention as the member scoping in PR #2.
        if (session('user_role') === 'Manager') {
            $saleStoreOwnerId = $sale->user?->getStoreOwnerId();
            if ($saleStoreOwnerId === null || (int) $saleStoreOwnerId !== (int) session('user_id')) {
                return response()->json(['message' => 'Sale not found.'], 404);
            }
        }

        $sale->load(['user', 'member', 'items.product']);
        return response()->json([
            'sale' => $sale,
        ]);
    }
}
