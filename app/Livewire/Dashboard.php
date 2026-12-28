<?php

namespace App\Livewire;

use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\CustodyLog;
use App\Models\MaintenanceRecord;
use App\Models\Sector;
use App\Models\User;
use Livewire\Component;

class Dashboard extends Component
{
    public function mount()
    {
        $this->authorize('system.access');
    }

    public function render()
    {
        $overdueMaintenances = MaintenanceRecord::overdue()
            ->with('asset')
            ->orderBy('next_maintenance_date')
            ->get();

        $upcomingMaintenances = MaintenanceRecord::upcoming(30)
            ->with('asset')
            ->orderBy('next_maintenance_date')
            ->get();

        return view('livewire.dashboard', [
            'totalAssets' => Asset::inCharge()->count(),
            'assetsInUse' => Asset::where('status', AssetStatus::EM_USO)->count(),
            'activeCustodies' => CustodyLog::open()->count(),
            'totalMilUsers' => User::count(),
            'totalSectors' => Sector::count(),
            'recentCustodies' => CustodyLog::latest()->take(5)->get(),
            'overdueMaintenances' => $overdueMaintenances,
            'upcomingMaintenances' => $upcomingMaintenances,
        ])->layout('layouts.sgaiti');
    }
}
