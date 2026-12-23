<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use App\Services\SettingsService;
use App\Livewire\Sager\SagerIndex;
use App\Livewire\Admin\Dialogfelter\ManageDialogfelter;
use App\Livewire\Admin\DropdownIndex;
use App\Livewire\AdminDashboard;
use App\Livewire\Admin\SystemSettings\ManageSettings;
use App\Livewire\Sager\SagEditor;
use App\Livewire\Sager\KreditorSagEditor;
use App\Livewire\Sager\KreditorSagerIndex;
use App\Livewire\Sager\Klientinformation;
use App\Livewire\Sager\KreditorSagView;
use App\Livewire\Sager\ShowAabneSager;
use App\Livewire\Counter;
use App\Livewire\Users\ManageUsers;
use App\Livewire\ManageRoles;
use App\Livewire\Admin\SagFieldManager;
use App\Livewire\Users\AssignMedarbejder;
use App\Livewire\Forms\UserForm;
use App\Livewire\Kreditorer\ManageKreditorer;
use App\Livewire\Kreditorer\CreateKreditor;
use App\Livewire\Kreditorer\UpdateKreditor;
use App\Livewire\Kreditorer\ManageKreditor;
use App\Livewire\Sager\ShowKreditorSager;
use App\Livewire\Users\ManageUser;
use App\Livewire\Sager\StatusPage;
use App\Livewire\Debitorer\ManageDebitorer;
use App\Livewire\Debitorer\UpdateDebitor;
use App\Livewire\Users\CreateUser;
use App\Livewire\Users\Showkreditorusers;
use App\Http\Controllers\sager\ImportExecuteController;
use App\Http\Controllers\SagerPrintController;
use App\Livewire\Users\UpdateUser;
use App\Livewire\Users\CreateMedarbejderUser;
use App\Livewire\Admin\Breve\BrevManager;
use App\Livewire\Users\Createkreditoruser;
use App\Livewire\Sagervalgliste\CreateSagervalgliste;
use App\Livewire\Sagervalgliste\ShowSagervalgliste;
use App\Livewire\Sagervalgliste\UpdateSagervalgliste;
use App\Livewire\Sagervalglistetype\CreateSagervalglistetype;
use App\Livewire\Sagervalglistetype\ShowSagervalglistetyper;
use App\Livewire\Sagervalglistetype\ShowSagervalglistetype;
use App\Livewire\Sagervalglistetype\UpdateSagervalglistetype;
use App\Livewire\Sager\AdminSagerFilter;
use App\Livewire\Sager\KreditorCreateSag;
use App\Livewire\Admin\Sager\ImportLogIndex;
use App\Livewire\ManageKreditorFieldSettings;
use App\Livewire\ManageDebitorFieldSettings;
use App\Livewire\ManageKonsulenterFieldSettings;
use App\Livewire\Konsulenter\ManageKonsulenter;
use App\Livewire\Konsulenter\CreateKonsulent;
use App\Livewire\ManageSagsbehandlerFieldSettings;
use App\Livewire\ManageSagerFieldSettings;
use App\Models\Sager;
use App\Models\Debitorer;
use App\Models\Kreditorer;
use App\Models\Konsulenter;
use App\Models\Medarbejdere;
use App\Models\User;
use App\Models\Sagsbehandler;
use App\Livewire\Autotekster\ShowAutotekster;
use App\Livewire\Autotekster\UpdateAutotekst;
use App\Livewire\Autotekster\CreateAutotekst;
use App\Livewire\Status\Index; 
use App\Livewire\Status\UpdateStatus;
use App\Livewire\Status\CreateStatus;
use App\Livewire\KTR\KTRindex;
use App\Livewire\KTR\CreateKTR;
use App\Livewire\KTR\UpdateKTR;
use App\Livewire\KTR\ShowKTR;
use App\Livewire\Bemaerkning\Bemaerkningindex;
use App\Livewire\Bemaerkning\CreateBemaerkning;
use App\Livewire\Bemaerkning\UpdateBemaerkning;
use App\Livewire\Bemaerkning\ShowBemaerkning;
use App\Livewire\Udlaeg\Udlaegindex;
use App\Livewire\Udlaeg\CreateUdlaeg;
use App\Livewire\Udlaeg\UpdateUdlaeg;
use App\Livewire\Udlaeg\ShowUdlaeg;
use App\Livewire\Afslutning\Afslutningindex;
use App\Livewire\Afslutning\CreateAfslutning;
use App\Livewire\Afslutning\UpdateAfslutning;
use App\Livewire\Afslutning\ShowAfslutning;
use App\Http\Controllers\sagerSortController;
use App\Livewire\Admin\FormBuilder;
use App\Livewire\Generated\DynamicFormRenderer;
use App\Livewire\Sager\MergeBrev;
use App\Http\Controllers\sager\ImportPreviewController;
use App\Http\Controllers\sager\ImportUploadController;
use App\Http\Controllers\sager\ImportFormController;
use App\Http\Controllers\sager\ImportSessionController;
use App\Http\Controllers\DokumenterController;
use App\Http\Controllers\BrevFilterController;
use App\Livewire\Dashboard\MedarbejderDashboard;
use App\Livewire\Kreditor\Dashboard;
use App\Models\Status;
use App\Livewire\SavedSearchResults;
use App\Livewire\SagSearch;
use App\Models\FormLayout;
use App\Livewire\Gdpr\SagerRetentionDashboard;
use App\Http\Controllers\GdprScanController;
use App\Livewire\Admin\SagDoctorDashboard;
use App\Livewire\BackupManager;
use App\Livewire\Admin\SystemSecurity;
use App\Livewire\Auth\TwoFactorLogin;
use App\Livewire\Auth\TwoFactorSetupRequired;
use App\Livewire\Tekster\ShowTekster;
use App\Livewire\Kreditor\Search;
use App\Livewire\Autotekster\AutotekstIndex;
use App\Livewire\Imports\DataImporter;
use App\Livewire\Admin\SystemSecuritySetup;
use App\Livewire\Admin\OnboardingWizard; 
use App\Livewire\Admin\Breve\BrevFeltManager;
use App\Livewire\Sager\SelectKreditorForImport;
use App\Models\SagLock;
use App\Models\SagActivity;
use App\Livewire\Admin\IpAccessManager;
use App\Livewire\Sager\VisBrev;

Route::get('/internal/force-logout', function (Illuminate\Http\Request $request) {
    $roleTarget = session('active_role_target', 'Medarbejder');
    $settings = app(\App\Services\SettingsService::class);

    // Find den korrekte skjulte login-url ud fra rollen
    $redirectUrl = match($roleTarget) {
        'Admin'    => $settings->get('login_url_admin', '/login/admin'),
        'Kreditor' => $settings->get('login_url_kreditor', '/login/kreditor'),
        default    => $settings->get('login_url_medarbejder', '/login/medarbejder'),
    };

    // Log af på serveren og ryd sessionen totalt
    Auth::logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    // Send brugeren direkte til den skjulte login-side med en statusbesked
    return redirect($redirectUrl)->with('status', 'Din session er udløbet på grund af inaktivitet. Log venligst ind igen.');
})->middleware(['auth']);

Route::middleware('auth')->post('/internal/keep-alive', function () {
    session()->put('last_active_at', now()->timestamp);
    return response()->noContent();
});

/*
|--------------------------------------------------------------------------
| LÅST STANDARD /LOGIN (GIVER 403 FORBIDDEN)
|--------------------------------------------------------------------------
*/
Route::get('/login', function () {
    abort(403, 'Adgang nægtet.');
})->name('login');

/*
|--------------------------------------------------------------------------
| FORSIDE & IP-BESKYTTEDE HEMMELIGE LOGIN ENDPOINTS
|--------------------------------------------------------------------------
*/
Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route('dashboard');
    }
    abort(403, 'Adgang nægtet.');
});


Route::middleware(['ip.whitelist', 'login.ip.whitelist'])->group(function () {
    $settings = app(SettingsService::class);

    $adminUrl       = $settings->get('login_url_admin', '/login/admin');
    $medarbejderUrl = $settings->get('login_url_medarbejder', '/login/medarbejder');
    $kreditorUrl    = $settings->get('login_url_kreditor', '/login/kreditor');

    // Hjælperfunktion til at tjekke om brugeren allerede er logget ind
    $redirectToDashboardIfAuthenticated = function () {
        if (auth()->check()) {
            $user = auth()->user();
            if ($user->hasRole('Kreditor') || $user->hasRole('kreditor')) {
                return redirect()->route('kreditor.dashboard');
            } elseif ($user->hasRole('Admin') || $user->hasRole('admin')) {
                return redirect()->route('admin.dashboard');
            }

            return redirect()->route('medarbejder.dashboard');
        }

        return null;
    };

    Route::get($adminUrl, function () use ($redirectToDashboardIfAuthenticated) {
        if ($redirect = $redirectToDashboardIfAuthenticated()) return $redirect;
        session(['active_role_target' => 'Admin']);
        return view('auth.login', ['roleTarget' => 'Admin']);
    })->name('login.admin');

    Route::get($medarbejderUrl, function () use ($redirectToDashboardIfAuthenticated) {
        if ($redirect = $redirectToDashboardIfAuthenticated()) return $redirect;
        session(['active_role_target' => 'Medarbejder']);
        return view('auth.login', ['roleTarget' => 'Medarbejder']);
    })->name('login.medarbejder');

    Route::get($kreditorUrl, function () use ($redirectToDashboardIfAuthenticated) {
        if ($redirect = $redirectToDashboardIfAuthenticated()) return $redirect;
        session(['active_role_target' => 'Kreditor']);
        return view('auth.login', ['roleTarget' => 'Kreditor']);
    })->name('login.kreditor');
});

/*
|--------------------------------------------------------------------------
| FORSIDE & STANDARD /LOGIN -> KASTER ALTID FORBIDDEN (403)
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route('dashboard');
    }
    abort(403, 'Adgang nægtet.');
});
/*
/*
|--------------------------------------------------------------------------
| FÆLLES AUTHENTICATED ROUTES (GÆLDER ALLE LOGGEDE BRUGERE)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'ip.access'])->group(function () {

    Route::get('/admin/dropdowns', DropdownIndex::class)->name('dropdowns.index');

    Route::get('/dashboard', function () {
        $user = auth()->user();

        return match ($user->getRoleNames()->first()) {
            'Admin'       => redirect()->route('admin.dashboard'),
            'Medarbejder' => redirect()->route('medarbejder.dashboard'),
            'Kreditor'    => redirect()->route('kreditor.dashboard'),
            default       => abort(403),
        };
    })->name('dashboard');

    Route::get('/dashboard/admin', AdminDashboard::class)
        ->name('admin.dashboard');

    Route::get('/dashboard/medarbejder', MedarbejderDashboard::class)
        ->name('medarbejder.dashboard');

    Route::post('/keep-alive', function () {
        session(['last_activity' => time()]);

        return response()->json(['status' => 'session extended']);
    });

    Route::post('/re-authenticate', function (Request $request) {
        $request->validate([
            'password' => 'required|string',
        ]);

        $user = Auth::user();

        if (! $user && session()->has('last_user_id')) {
            $user = User::find(session('last_user_id'));
        }

        if ($user && Hash::check($request->password, $user->password)) {
            Auth::login($user);
            $request->session()->regenerate();

            return response()->json([
                'success' => true,
                'message' => 'Session genoprettet',
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'Forkert adgangskode.',
        ], 422);
    });

    Route::get('/admin/ip-adgang', IpAccessManager::class)
        ->name('admin.ip-access');
});

/*
|--------------------------------------------------------------------------
| ADMIN-ONLY ROUTES
|--------------------------------------------------------------------------
*/
/*
|--------------------------------------------------------------------------
| ADMIN-ONLY ROUTES
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'verified', 'role:Admin'])
    ->group(function () {

        /* SAGER */
        Route::get('/sager', SagerIndex::class)->name('sager.index');
        Route::get('/sager/create', SagEditor::class)->name('sager.create');
        Route::get('/sager/{sag}/edit', App\Livewire\Sager\SagEditor::class)
        ->name('sager.edit')
        ->withTrashed()
        ->missing(function () {
            return redirect()->route('sager.index')->with('success', 'Sagen blev slettet.');
        });

        Route::get('/dialogfelter', ManageDialogfelter::class)->name('admin.dialogfelter');

        Route::get('/admin/dokumenter-portal', \App\Livewire\Admin\DokumenterPortal::class)
        ->name('admin.dokumenter.portal');

        // 🟢 TILFØJET: Admin-ruter til sagsfaner (så Admin ikke skal bruge /medarbejder/)
        Route::get('/sager/{sag}/bogholderi', \App\Livewire\Sager\Bogholderi::class)->name('sager.bogholderi');
        Route::get('/sager/{sag}/historik', \App\Livewire\Sager\Historik::class)->name('sager.historik');
        Route::get('/sager/{sag}/klientinformation', Klientinformation::class)->name('sager.klientinformation');
        
        Route::get('/sager/search', SagSearch::class)->name('sager.search');
        Route::get('/admin/sager/import-log', ImportLogIndex::class)->name('sager.import.log');
        
        Route::post('/sager/import/{kreditor}/mapping', [ImportExecuteController::class, 'previewMapping'])
            ->name('sager.import.mapping');

        Route::get('/sager/import', SelectKreditorForImport::class)
        ->name('sager.import');

        Route::post('/sager/import/{kreditor?}/run', [ImportExecuteController::class, 'run'])
            ->name('sager.import.run');

        Route::get('/sager/import/session/{session}/retry', [ImportExecuteController::class, 'retrySession'])
            ->name('sager.import.session.retry');

        Route::put('/sager/import/templates/{template}', [ImportExecuteController::class, 'updateTemplate'])
                ->name('sager.import.templates.update');

        Route::delete('/sager/import/templates/{template}', [ImportExecuteController::class, 'destroyTemplate'])
            ->name('sager.import.templates.destroy');

        Route::get('/sager/aabne', ShowAabneSager::class)->name('sager.aabne');
        
        /* SYSTEM & SECURITY */
        
        Route::get('/setup/security', SystemSecuritySetup::class)->name('setup.security');
        Route::get('/setup/wizard', OnboardingWizard::class)->name('setup.wizard');

        Route::get('/admin/system-settings', ManageSettings::class)
            ->name('admin.system-settings.index');

        /* FIELD SETTINGS */
        Route::prefix('fields')->group(function () {
            Route::get('/kreditor', ManageKreditorFieldSettings::class)->name('fields.kreditor');
            Route::get('/debitor', ManageDebitorFieldSettings::class)->name('fields.debitor');
            Route::get('/konsulenter', ManageKonsulenterFieldSettings::class)->name('fields.konsulenter');
            Route::get('/sagsbehandler', ManageSagsbehandlerFieldSettings::class)->name('fields.sagsbehandler');
            Route::get('/sager', ManageSagerFieldSettings::class)->name('fields.sager');

            Route::get('/breve/felter', BrevFeltManager::class)->name('admin.breve.felter');
        });

        /* KREDITORER */
        Route::prefix('kreditorer')->group(function () {
            Route::get('/', ManageKreditorer::class)->name('kreditorer.index');
            Route::get('/create', CreateKreditor::class)->name('kreditorer.create');
            Route::get('/{kreditor}/edit', UpdateKreditor::class)->name('kreditorer.edit');
            Route::get('/{kreditor}/show', ManageKreditor::class)->name('kreditor.manage')->withTrashed();
            Route::get('/{kreditor}/sager', ShowKreditorSager::class)->name('kreditorer.sager');
        });

        /* DEBITORER */
        Route::prefix('debitorer')->group(function () {
            Route::get('/', ManageDebitorer::class)->name('debitorer.index');
            Route::get('/{debitor}/edit', UpdateDebitor::class)->name('debitorer.edit');
        });

        Route::get('/autotekster', AutotekstIndex::class)->name('autotekster.index');

        /* STATUS ROUTES */
        Route::prefix('admin/sager/status')->name('admin.sager.status.')->group(function () {
            Route::get('/', Index::class)->name('index');             
            Route::get('/create', CreateStatus::class)->name('create');      
            Route::get('/{status}', StatusPage::class)->name('show');        
            Route::get('/{status}/edit', UpdateStatus::class)->name('edit'); 
        });

        Route::prefix('/ktr')->name('ktr.')->group(function () {
            Route::get('/', KTRindex::class)->name('index');
            Route::get('/create', CreateKTR::class)->name('create');
            Route::get('/{ktr}', ShowKTR::class)->name('show');
            Route::get('/{ktr}/edit', UpdateKTR::class)->name('edit');
        });

        Route::get('/bemaerkning', BemaerkningIndex::class)->name('bemaerkning.index');
        Route::get('/bemaerkning/create', CreateBemaerkning::class)->name('bemaerkning.create');
        Route::get('/bemaerkning/{bemaerkning}', ShowBemaerkning::class)->name('bemaerkning.show');
        Route::get('/bemaerkning/{bemaerkning}/edit', UpdateBemaerkning::class)->name('bemaerkning.edit');

        Route::get('/udlaeg', UdlaegIndex::class)->name('udlaeg.index');
        Route::get('/udlaeg/create', CreateUdlaeg::class)->name('udlaeg.create');
        Route::get('udlaeg/{udlag}', ShowUdlaeg::class)->name('udlaeg.show');
        Route::get('/udlaeg/{udlaeg}/edit', UpdateUdlaeg::class)->name('udlaeg.edit');

        Route::get('/afslutning', AfslutningIndex::class)->name('afslutning.index');
        Route::get('/afslutning/create', Createafslutning::class)->name('afslutning.create');
        Route::get('afslutning/{afslutning}', ShowAfslutning::class)->name('afslutning.show');
        Route::get('/afslutning/{afslutning}/edit', Updateafslutning::class)->name('afslutning.edit');

        Route::prefix('users')->as('users.')->group(function () {
            Route::get('/', ManageUsers::class)->name('index');
            Route::get('/manage-users', ManageUsers::class)->name('manage-users');
            Route::get('/create', CreateUser::class)->name('create');
            Route::get('/{user}', ManageUser::class)->name('user.manage')->withTrashed();
        });

        Route::prefix('konsulenter')->as('konsulenter.')->group(function () {
            Route::get('/', ManageKonsulenter::class)->name('index');
            Route::get('/manage-konsulenter', ManageKonsulenter::class)->name('manage-konsulenter');
            Route::get('/create', CreateKonsulent::class)->name('create');
        });

        Route::get('/manage-roles', ManageRoles::class)->name('roles.index');

        Route::get('/backups', BackupManager::class)->name('backups.index');
        Route::get('/admin/backups', BackupManager::class)->name('admin.backups');
        Route::get('/tekster', ShowTekster::class)->name('tekster.index');
        Route::get('/gdpr/sager-retention', SagerRetentionDashboard::class)->name('gdpr.sager.retention');
        
        Route::get('/admin/sager/search', function () {
            return view('livewire.admin.sager.search');
        })->name('lukkede.sager.search');

        Route::get('/saved-search/{saved}/results', SavedSearchResults::class)->name('saved-search.results');
    
        Route::prefix('admin/import')
        ->name('import.')
        ->middleware(['auth', 'verified', 'role:Admin'])
        ->group(function () {
            Route::get('/', DataImporter::class)->name('index');
        });
        // 1. Admin login view
        Route::prefix('sager/import')
    ->name('sager.import.')
    ->middleware(['auth', 'verified'])
    ->group(function () {
        Route::get('/{kreditor}', [ImportFormController::class, 'show'])->name('form');
        Route::post('/upload/{kreditor}', [ImportUploadController::class, 'upload'])->name('upload');
        Route::get('/preview/{kreditor}', [ImportPreviewController::class, 'show'])->name('preview');
        Route::post('/execute/{kreditor}', [ImportExecuteController::class, 'run'])->name('execute');
        Route::get('/session/{session}', [ImportSessionController::class, 'show'])->name('session');
        Route::post('/session/{session}/rollback', [ImportExecuteController::class, 'rollback'])->name('session.rollback');
    });

    Route::get('/sager/import', SelectKreditorForImport::class)->middleware(['auth', 'verified'])->name('sager.import');

    Route::get('/admin/doctor-norton', SagDoctorDashboard::class)->name('sager.doctor');
    Route::get('/breve/rediger', BrevManager::class)->name('admin.breve.rediger');

    Route::get('/breve/filter', [BrevFilterController::class, 'index'])->name('breve.filter');
    Route::post('/breve/filter/{brevID}', [BrevFilterController::class, 'update'])->name('breve.filter.update');
    Route::post('/breve/sortering', [BrevFilterController::class, 'updateSorting'])->name('breve.sortering.update');
});

/*
|--------------------------------------------------------------------------
| MEDARBEJDER ROUTES
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role:Medarbejder'])
    ->prefix('medarbejder')
    ->name('medarbejder.')
    ->group(function () {
        Route::get('/dashboard', MedarbejderDashboard::class)->name('dashboard');
        Route::get('/sager', SagerIndex::class)->name('sager.index');
        Route::get('/sager/create', SagEditor::class)->name('sager.create');
        // Route::get('/sager/search', SagSearch::class)->name('sager.search');
        Route::get('/sager/search', \App\Livewire\Medarbejder\SagSearch::class)->name('sager.search');
        Route::get('/sager/{sag}/edit', SagEditor::class)->whereNumber('sag')->name('sager.edit');

        Route::get('/sager/{sag}/bogholderi', \App\Livewire\Sager\Bogholderi::class)->name('sager.bogholderi');
        Route::get('/sager/{sag}/historik', \App\Livewire\Sager\Historik::class)->name('sager.historik');
        Route::get('/sager/{sag}/klientinformation', Klientinformation::class)->name('sager.klientinformation');
    });

/*
|--------------------------------------------------------------------------
| KREDITOR ROUTES
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'verified', 'role:Kreditor'])
    ->prefix('kreditor')
    ->name('kreditor.')
    ->group(function () {
        Route::get('/dashboard', Dashboard::class)->name('dashboard');
        Route::get('/sag/opret', KreditorSagEditor::class)->name('sag.create');
        Route::get('/sager', KreditorSagerIndex::class)->name('sager.index');
        Route::get('/sager/{sag}', KreditorSagView::class)->whereNumber('sag')->name('sag.view');
        Route::get('/sager/{sag}/klientinformation', Klientinformation::class)->name('sager.klientinformation');
        Route::get('/search', Search::class)->name('search');
    });

/*
|--------------------------------------------------------------------------
| DIVERSE HJÆLPE- OG AUTH-ROUTES
|--------------------------------------------------------------------------
*/

Route::post('/sager/release-lock', function (Request $request) {
    $sagId = (int) $request->input('sag_id');

    if (! $sagId || ! auth()->check()) {
        return response()->noContent();
    }

    $deleted = SagLock::where('sag_id', $sagId)
        ->where('user_id', auth()->id())
        ->where('currentsag_locked', false)
        ->delete();

    if ($deleted > 0) {
        SagActivity::where('sag_id', $sagId)
            ->where('user_id', auth()->id())
            ->update([
                'is_editing' => false,
            ]);
    }

    return response()->noContent();
})->middleware('auth')->name('sager.release-lock');

Route::get('/sager/papirkurv', \App\Livewire\Sager\SagerDataTable::class)
    ->defaults('mode', 'trash')
    ->name('sager.papirkurv');

Route::get('/two-factor-login', TwoFactorLogin::class)->name('two-factor.login');
Route::get('/two-factor-setup-required', TwoFactorSetupRequired::class)->name('two-factor.setup-required');

Route::get('/refresh-csrf', function () {
    return response()->json([
        'token' => csrf_token()
    ]);
});

Route::middleware(['auth', 'verified', 'role:Admin|Medarbejder|Kreditor'])
    ->prefix('sager/{sag}/dokumenter')
    ->name('sager.dokumenter.')
    ->group(function () {
        Route::get('/', [DokumenterController::class, 'index'])->name('index');
        Route::post('/', [DokumenterController::class, 'store'])->name('store');
        Route::get('/{dokument}/download', [DokumenterController::class, 'download'])->name('download');
        Route::delete('/{dokument}', [DokumenterController::class, 'destroy'])->name('destroy');

        Route::get('/download-all', [DokumenterController::class, 'downloadAll'])
            ->name('downloadAll');
    });

Route::middleware(['auth', 'verified', 'role:Admin'])
    ->prefix('sager/dokumenter')
    ->name('sager.dokumenter.')
    ->group(function () {
        Route::post('/import-legacy', [DokumenterController::class, 'importLegacy'])
            ->name('import-legacy');
    });

Route::middleware(['auth', 'role:Admin|Medarbejder'])
    ->prefix('medarbejder') // eller jeres faktiske sager-prefix
    ->name('medarbejder.')
    ->group(function () {
        Route::get('/sager/{sag}/breve', VisBrev::class)->name('sager.breve');
    });
    

    Route::get('/sager/{sag}/print', [SagerPrintController::class, 'show'])->name('sager.print');