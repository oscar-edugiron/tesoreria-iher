<?php

use App\Http\Controllers\AcademicYearController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\ChargeConceptController;
use App\Http\Controllers\ChargeController;
use App\Http\Controllers\EnrollmentController;
use App\Http\Controllers\FeeController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [SessionController::class, 'create'])->name('login');
    Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:login');
});

Route::middleware(['auth', EnsureUserIsActive::class])->group(function (): void {
    Route::view('/panel', 'dashboard')->middleware('can:dashboard.view')->name('dashboard');
    Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');
    Route::get('/users', [UserController::class, 'index'])->middleware('can:users.view')->name('users.index');
    Route::get('/users/create', [UserController::class, 'create'])->middleware('can:users.create')->name('users.create');
    Route::post('/users', [UserController::class, 'store'])->middleware('can:users.create')->name('users.store');
    Route::get('/users/{user}/edit', [UserController::class, 'edit'])->middleware('can:users.update')->name('users.edit');
    Route::put('/users/{user}', [UserController::class, 'update'])->middleware('can:users.update')->name('users.update');
    Route::patch('/users/{user}/deactivate', [UserController::class, 'deactivate'])->middleware('can:users.deactivate')->name('users.deactivate');
    Route::get('/students', [StudentController::class, 'index'])->middleware('can:students.view')->name('students.index');
    Route::get('/students/create', [StudentController::class, 'create'])->middleware('can:students.create')->name('students.create');
    Route::post('/students', [StudentController::class, 'store'])->middleware('can:students.create')->name('students.store');
    Route::get('/students/{student}', [StudentController::class, 'show'])->middleware('can:students.view')->name('students.show');
    Route::get('/students/{student}/edit', [StudentController::class, 'edit'])->middleware('can:students.update')->name('students.edit');
    Route::put('/students/{student}', [StudentController::class, 'update'])->middleware('can:students.update')->name('students.update');
    Route::get('/students/{student}/enrollments/create', [EnrollmentController::class, 'create'])->middleware('can:enrollments.create')->name('enrollments.create');
    Route::post('/students/{student}/enrollments', [EnrollmentController::class, 'store'])->middleware('can:enrollments.create')->name('enrollments.store');
    Route::get('/enrollments/{enrollment}/edit', [EnrollmentController::class, 'edit'])->middleware('can:enrollments.update')->name('enrollments.edit');
    Route::put('/enrollments/{enrollment}', [EnrollmentController::class, 'update'])->middleware('can:enrollments.update')->name('enrollments.update');
    Route::get('/enrollments/{enrollment}/withdraw', [EnrollmentController::class, 'withdrawForm'])->middleware('can:enrollments.update')->name('enrollments.withdraw.form');
    Route::patch('/enrollments/{enrollment}/withdraw', [EnrollmentController::class, 'withdraw'])->middleware('can:enrollments.update')->name('enrollments.withdraw');
    Route::get('/enrollments/{enrollment}/reenter', [EnrollmentController::class, 'reenterForm'])->middleware('can:enrollments.update')->name('enrollments.reenter.form');
    Route::patch('/enrollments/{enrollment}/reenter', [EnrollmentController::class, 'reenter'])->middleware('can:enrollments.update')->name('enrollments.reenter');
    Route::get('/catalogs', [CatalogController::class, 'home'])->middleware('can:catalogs.manage')->name('catalogs.home');
    Route::get('/catalogs/{catalog}', [CatalogController::class, 'index'])->middleware('can:catalogs.manage')->whereIn('catalog', CatalogController::KEYS)->name('catalogs.index');
    Route::get('/catalogs/{catalog}/create', [CatalogController::class, 'create'])->middleware('can:catalogs.manage')->whereIn('catalog', CatalogController::KEYS)->name('catalogs.create');
    Route::post('/catalogs/{catalog}', [CatalogController::class, 'store'])->middleware('can:catalogs.manage')->whereIn('catalog', CatalogController::KEYS)->name('catalogs.store');
    Route::get('/catalogs/{catalog}/{id}/edit', [CatalogController::class, 'edit'])->middleware('can:catalogs.manage')->whereIn('catalog', CatalogController::KEYS)->where('id', '[0-9]{1,18}')->name('catalogs.edit');
    Route::put('/catalogs/{catalog}/{id}', [CatalogController::class, 'update'])->middleware('can:catalogs.manage')->whereIn('catalog', CatalogController::KEYS)->where('id', '[0-9]{1,18}')->name('catalogs.update');
    Route::patch('/catalogs/{catalog}/{id}/deactivate', [CatalogController::class, 'deactivate'])->middleware('can:catalogs.manage')->whereIn('catalog', CatalogController::KEYS)->where('id', '[0-9]{1,18}')->name('catalogs.deactivate');
    Route::patch('/catalogs/{catalog}/{id}/activate', [CatalogController::class, 'activate'])->middleware('can:catalogs.manage')->whereIn('catalog', CatalogController::KEYS)->where('id', '[0-9]{1,18}')->name('catalogs.activate');
    Route::get('/academic-years', [AcademicYearController::class, 'index'])->middleware('can:catalogs.manage')->name('academic-years.index');
    Route::get('/academic-years/create', [AcademicYearController::class, 'create'])->middleware('can:catalogs.manage')->name('academic-years.create');
    Route::post('/academic-years', [AcademicYearController::class, 'store'])->middleware('can:catalogs.manage')->name('academic-years.store');
    Route::get('/academic-years/{academicYear}/edit', [AcademicYearController::class, 'edit'])->middleware('can:catalogs.manage')->name('academic-years.edit');
    Route::put('/academic-years/{academicYear}', [AcademicYearController::class, 'update'])->middleware('can:catalogs.manage')->name('academic-years.update');
    Route::patch('/academic-years/{academicYear}/deactivate', [AcademicYearController::class, 'deactivate'])->middleware('can:catalogs.manage')->name('academic-years.deactivate');
    Route::patch('/academic-years/{academicYear}/activate', [AcademicYearController::class, 'activate'])->middleware('can:catalogs.manage')->name('academic-years.activate');
    Route::get('/charge-concepts', [ChargeConceptController::class, 'index'])->middleware('can:fees.manage')->name('charge-concepts.index');
    Route::get('/charge-concepts/create', [ChargeConceptController::class, 'create'])->middleware('can:fees.manage')->name('charge-concepts.create');
    Route::post('/charge-concepts', [ChargeConceptController::class, 'store'])->middleware('can:fees.manage')->name('charge-concepts.store');
    Route::get('/charge-concepts/{chargeConcept}/edit', [ChargeConceptController::class, 'edit'])->middleware('can:fees.manage')->name('charge-concepts.edit');
    Route::put('/charge-concepts/{chargeConcept}', [ChargeConceptController::class, 'update'])->middleware('can:fees.manage')->name('charge-concepts.update');
    Route::patch('/charge-concepts/{chargeConcept}/deactivate', [ChargeConceptController::class, 'deactivate'])->middleware('can:fees.manage')->name('charge-concepts.deactivate');
    Route::patch('/charge-concepts/{chargeConcept}/activate', [ChargeConceptController::class, 'activate'])->middleware('can:fees.manage')->name('charge-concepts.activate');
    Route::get('/fees', [FeeController::class, 'index'])->middleware('can:fees.manage')->name('fees.index');
    Route::get('/fees/create', [FeeController::class, 'create'])->middleware('can:fees.manage')->name('fees.create');
    Route::post('/fees', [FeeController::class, 'store'])->middleware('can:fees.manage')->name('fees.store');
    Route::get('/fees/{fee}/edit', [FeeController::class, 'edit'])->middleware('can:fees.manage')->name('fees.edit');
    Route::put('/fees/{fee}', [FeeController::class, 'update'])->middleware('can:fees.manage')->name('fees.update');
    Route::patch('/fees/{fee}/deactivate', [FeeController::class, 'deactivate'])->middleware('can:fees.manage')->name('fees.deactivate');
    Route::patch('/fees/{fee}/activate', [FeeController::class, 'activate'])->middleware('can:fees.manage')->name('fees.activate');
    Route::get('/enrollments/{enrollment}/charges/generate', [ChargeController::class, 'previewGeneration'])->middleware('can:charges.create')->name('enrollments.charges.preview');
    Route::post('/enrollments/{enrollment}/charges/generate', [ChargeController::class, 'generate'])->middleware('can:charges.create')->name('enrollments.charges.generate');
    Route::get('/students/{student}/charges/create', [ChargeController::class, 'createOther'])->middleware('can:charges.create')->name('students.charges.create');
    Route::post('/students/{student}/charges', [ChargeController::class, 'storeOther'])->middleware('can:charges.create')->name('students.charges.store');
    Route::get('/students/{student}/account', [ChargeController::class, 'account'])->middleware('can:charges.view')->name('students.account');
    Route::get('/charges/{charge}/void', [ChargeController::class, 'voidForm'])->middleware('can:charges.void')->name('charges.void.form');
    Route::patch('/charges/{charge}/void', [ChargeController::class, 'void'])->middleware('can:charges.void')->name('charges.void');
});
