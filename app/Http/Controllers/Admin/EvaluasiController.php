<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\DinasAdmin;
use App\Models\Ticket;
use Illuminate\Http\Request;
use Carbon\Carbon;

class EvaluasiController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'month' => ['nullable', 'date_format:Y-m'],
            'department' => ['nullable', 'string'],
            'status_sla' => ['nullable', 'in:Semua Status,Terpenuhi,Mendekati,Terlewati'],
        ]);

        // Mengambil daftar nama dinas dari tabel dinas_admins untuk dropdown filter
        $departments = DinasAdmin::select('id', 'nama_dinas as name')->orderBy('nama_dinas')->get();

        $query = Service::with(['tickets']);

        // Filter berdasarkan department_name pada tabel services
        if (!empty($validated['department']) && $validated['department'] !== 'Semua Perangkat') {
            $deptName = $validated['department'];
            $query->where('department_name', $deptName);
        }

        $services = $query->get();

        $startDate = !empty($validated['start_date'])
            ? Carbon::parse($validated['start_date'])->startOfDay()
            : null;
        $endDate = !empty($validated['end_date'])
            ? Carbon::parse($validated['end_date'])->endOfDay()
            : null;
        $reportMonth = !empty($validated['month'])
            ? Carbon::createFromFormat('Y-m', $validated['month'])->startOfMonth()
            : null;

        if ($reportMonth) {
            $periodLabel = $reportMonth->copy()->locale('id')->translatedFormat('F Y');
        } elseif ($startDate && $endDate) {
            $periodLabel = $startDate->copy()->locale('id')->translatedFormat('j F Y')
                . ' - '
                . $endDate->copy()->locale('id')->translatedFormat('j F Y');
        } elseif ($startDate) {
            $periodLabel = 'Sejak ' . $startDate->copy()->locale('id')->translatedFormat('j F Y');
        } elseif ($endDate) {
            $periodLabel = 'Sampai ' . $endDate->copy()->locale('id')->translatedFormat('j F Y');
        } else {
            $periodLabel = 'Semua Periode';
        }
        
        $maxHours = 8; 
        $now = Carbon::now();

        $services->transform(function ($service) use ($startDate, $endDate, $reportMonth, $maxHours, $now) {
            $ticketsQuery = $service->tickets();

            if ($startDate && $endDate) {
                $ticketsQuery->whereBetween('created_at', [$startDate, $endDate]);
            } elseif ($startDate) {
                $ticketsQuery->where('created_at', '>=', $startDate);
            } elseif ($endDate) {
                $ticketsQuery->where('created_at', '<=', $endDate);
            }

            if ($reportMonth) {
                $ticketsQuery
                    ->whereYear('created_at', $reportMonth->year)
                    ->whereMonth('created_at', $reportMonth->month);
            }

            $tickets = $ticketsQuery->get();
            $totalTickets = $tickets->count();

            $overdueCount = 0;
            if ($totalTickets > 0) {
                $overdueTickets = $tickets->filter(function ($ticket) use ($maxHours, $now, &$overdueCount) {
                    $isDone = in_array(strtoupper($ticket->status), ['RESOLVED', 'COMPLETED', 'CLOSED']);
                    if ($isDone) return false;
                    
                    $deadline = Carbon::parse($ticket->created_at)->addHours($maxHours);
                    $isOver = $now->greaterThan($deadline);
                    
                    if ($isOver) $overdueCount++;
                    return $isOver;
                });

                $kepatuhan = round((($totalTickets - $overdueTickets->count()) / $totalTickets) * 100, 1);
            } else {
                $kepatuhan = ($startDate || $endDate || $reportMonth) ? null : 100.0;
            }

            $service->total_tickets = $totalTickets;
            $service->overdue_tickets = $overdueCount;
            $service->kepatuhan_sla = $kepatuhan;
            $service->target_sla = (float) ($service->target_sla ?? 99.9);
            return $service;
        });

        // Target minimal kepatuhan sesuai SK & Modul (99.9%)
        $targetMinimal = 99.9;

        if (!empty($validated['status_sla']) && $validated['status_sla'] !== 'Semua Status') {
            $status = strtolower($validated['status_sla']);
            $services = $services->filter(function($service) use ($status) {
                if (is_null($service->kepatuhan_sla)) return false;
                if ($status == 'terpenuhi' && $service->kepatuhan_sla >= $service->target_sla) return true;
                if ($status == 'mendekati' && $service->kepatuhan_sla >= 85 && $service->kepatuhan_sla < $service->target_sla) return true;
                if ($status == 'terlewati' && $service->kepatuhan_sla < 85) return true;
                return false;
            });
        }

        $totalLayanan = $services->count();
        $rataKepatuhan = $totalLayanan > 0 ? round($services->avg('kepatuhan_sla'), 1) : 100;
        
        $slaTerpenuhi = $services->filter(
            fn ($service) => !is_null($service->kepatuhan_sla)
                && $service->kepatuhan_sla >= $service->target_sla
        )->count();
        $slaMendekati = $services->filter(
            fn ($service) => !is_null($service->kepatuhan_sla)
                && $service->kepatuhan_sla >= 85
                && $service->kepatuhan_sla < $service->target_sla
        )->count();
        $slaTerlewati = $services->filter(
            fn ($service) => !is_null($service->kepatuhan_sla)
                && $service->kepatuhan_sla < 85
        )->count();
        $totalPelanggaran = $services->sum('overdue_tickets');

        // Hitung distribusi pelanggaran per kategori tiket secara dinamis
        $allTickets = Ticket::all();
        $totalAllViolations = 0;
        $categoryViolations = [];

        foreach ($allTickets as $ticket) {
            $isDone = in_array(strtoupper($ticket->status), ['RESOLVED', 'COMPLETED', 'CLOSED']);
            $deadline = Carbon::parse($ticket->created_at)->addHours($maxHours);
            
            if (!$isDone && $now->greaterThan($deadline)) {
                $cat = $ticket->category ?? 'umum';
                $categoryViolations[$cat] = ($categoryViolations[$cat] ?? 0) + 1;
                $totalAllViolations++;
            }
        }

        $categoryPercentages = [];
        foreach ($categoryViolations as $cat => $count) {
            $categoryPercentages[$cat] = $totalAllViolations > 0 ? round(($count / $totalAllViolations) * 100) : 0;
        }

        // Hitung tren kepatuhan SLA per bulan untuk tahun berjalan
        $currentYear = $now->year;
        $monthlyCompliance = [];
        
        for ($m = 1; $m <= 12; $m++) {
            $monthTickets = Ticket::whereMonth('created_at', $m)
                                   ->whereYear('created_at', $currentYear)
                                   ->get();
            
            $totalM = $monthTickets->count();
            if ($totalM > 0) {
                $overdueM = $monthTickets->filter(function ($t) use ($maxHours, $now) {
                    $isDone = in_array(strtoupper($t->status), ['RESOLVED', 'COMPLETED', 'CLOSED']);
                    if ($isDone) return false;
                    
                    $deadline = Carbon::parse($t->created_at)->addHours($maxHours);
                    return $now->greaterThan($deadline);
                })->count();

                $comp = round((($totalM - $overdueM) / $totalM) * 100);
                $monthlyCompliance[] = $comp;
            } else {
                $monthlyCompliance[] = 100;
            }
        }

        $pointsArray = [];
        $xStep = 700 / 11;
        
        foreach ($monthlyCompliance as $index => $val) {
            $x = round($index * $xStep, 1);
            $y = round(175 - (($val / 100) * 160), 1);
            $pointsArray[] = "{$x},{$y}";
        }
        $chartPoints = implode(' ', $pointsArray);

        // Koordinat dinamis untuk garis target minimal 99.9% pada grafik SVG
        $targetY = round(175 - (($targetMinimal / 100) * 160), 1);
        $targetPoints = "0,{$targetY} 700,{$targetY}";

        return view('admin.evaluasi', compact(
            'services', 
            'periodLabel',
            'totalLayanan', 
            'rataKepatuhan', 
            'targetMinimal',
            'slaTerpenuhi', 
            'slaMendekati', 
            'slaTerlewati', 
            'totalPelanggaran',
            'departments',
            'categoryPercentages',
            'totalAllViolations',
            'chartPoints',
            'targetPoints'
        ));
    }

    public function exportPdf(Request $request)
    {
        $validated = $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'month' => ['nullable', 'date_format:Y-m'],
            'department' => ['nullable', 'string'],
            'status_sla' => ['nullable', 'in:Semua Status,Terpenuhi,Mendekati,Terlewati'],
        ]);

        $maxHours = 8; 
        $targetMinimal = 99.9;
        $query = Service::with(['tickets']);

        if (!empty($validated['department']) && $validated['department'] !== 'Semua Perangkat') {
            $query->where('department_name', $validated['department']);
        }

        $services = $query->get();
        $now = Carbon::now();
        $startDate = !empty($validated['start_date'])
            ? Carbon::parse($validated['start_date'])->startOfDay()
            : null;
        $endDate = !empty($validated['end_date'])
            ? Carbon::parse($validated['end_date'])->endOfDay()
            : null;
        $reportMonth = !empty($validated['month'])
            ? Carbon::createFromFormat('Y-m', $validated['month'])->startOfMonth()
            : null;

        if ($reportMonth) {
            $periodLabel = $reportMonth->copy()->locale('id')->translatedFormat('F Y');
        } elseif ($startDate && $endDate) {
            $periodLabel = $startDate->copy()->locale('id')->translatedFormat('j F Y')
                . ' - '
                . $endDate->copy()->locale('id')->translatedFormat('j F Y');
        } elseif ($startDate) {
            $periodLabel = 'Sejak ' . $startDate->copy()->locale('id')->translatedFormat('j F Y');
        } elseif ($endDate) {
            $periodLabel = 'Sampai ' . $endDate->copy()->locale('id')->translatedFormat('j F Y');
        } else {
            $periodLabel = 'Semua Periode';
        }

        $services->transform(function ($service) use ($startDate, $endDate, $reportMonth, $maxHours, $now) {
            $ticketsQuery = $service->tickets();

            if ($startDate && $endDate) {
                $ticketsQuery->whereBetween('created_at', [$startDate, $endDate]);
            } elseif ($startDate) {
                $ticketsQuery->where('created_at', '>=', $startDate);
            } elseif ($endDate) {
                $ticketsQuery->where('created_at', '<=', $endDate);
            }

            if ($reportMonth) {
                $ticketsQuery
                    ->whereYear('created_at', $reportMonth->year)
                    ->whereMonth('created_at', $reportMonth->month);
            }

            $tickets = $ticketsQuery->get();
            $totalTickets = $tickets->count();
            if ($totalTickets > 0) {
                $overdueTickets = $tickets->filter(function ($ticket) use ($maxHours, $now) {
                    $isDone = in_array(strtoupper($ticket->status), ['RESOLVED', 'COMPLETED', 'CLOSED']);
                    if ($isDone) return false;
                    
                    $deadline = Carbon::parse($ticket->created_at)->addHours($maxHours);
                    return $now->greaterThan($deadline);
                })->count();

                $kepatuhan = round((($totalTickets - $overdueTickets) / $totalTickets) * 100, 1);
            } else {
                $kepatuhan = ($startDate || $endDate || $reportMonth) ? null : 100.0;
            }

            $service->total_tickets = $totalTickets;
            $service->kepatuhan_sla = $kepatuhan;
            $service->target_sla = (float) ($service->target_sla ?? 99.9);
            return $service;
        });

        if (!empty($validated['status_sla']) && $validated['status_sla'] !== 'Semua Status') {
            $status = strtolower($validated['status_sla']);
            $services = $services->filter(function ($service) use ($status) {
                if (is_null($service->kepatuhan_sla)) return false;
                if ($status === 'terpenuhi') return $service->kepatuhan_sla >= $service->target_sla;
                if ($status === 'mendekati') {
                    return $service->kepatuhan_sla >= 85 && $service->kepatuhan_sla < $service->target_sla;
                }
                return $service->kepatuhan_sla < 85;
            });
        }

        return view('admin.evaluasi-pdf', compact(
            'services',
            'targetMinimal',
            'periodLabel'
        ));
    }
}