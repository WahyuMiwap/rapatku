<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Employee;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

class AdminEmployeeController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $divisi = trim((string) $request->query('divisi', 'all'));

        $escapedQ = addcslashes($q, '%_\\');

        $employees = Employee::query()
            ->when($q, function ($query) use ($escapedQ) {
                $query->where(function ($w) use ($escapedQ) {
                    $w->where('nama_lengkap', 'like', "%{$escapedQ}%")
                        ->orWhere('jabatan', 'like', "%{$escapedQ}%")
                        ->orWhere('divisi', 'like', "%{$escapedQ}%");
                });
            })
            ->when($divisi && $divisi !== 'all', fn ($query) => $query->where('divisi', $divisi))
            ->orderBy('nama_lengkap')
            ->paginate(15)
            ->withQueryString();

        $categories = Category::getList();

        return view('admin.employees.index', compact(
            'employees', 'categories', 'q', 'divisi'
        ));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nama_lengkap' => ['required', 'string', 'min:3', 'max:150'],
            'jabatan' => ['required', 'string', 'max:150'],
            'divisi' => ['required', 'string', 'max:100'],
            'jenis_kelamin' => ['required', 'in:L,P'],
        ], [
            'nama_lengkap.required' => 'Nama lengkap wajib diisi.',
            'jabatan.required' => 'Jabatan wajib diisi.',
            'divisi.required' => 'Divisi wajib dipilih.',
            'jenis_kelamin.required' => 'Jenis kelamin wajib dipilih.',
        ]);

        try {
            $employee = Employee::create([
                'nama_lengkap' => $validated['nama_lengkap'],
                'jabatan' => $validated['jabatan'],
                'divisi' => $validated['divisi'],
                'jenis_kelamin' => $validated['jenis_kelamin'],
                'is_active' => true,
            ]);
        } catch (QueryException $e) {
            // Race duplikat (double-tap tombol Simpan) -> ditolak unique constraint di DB.
            if ((string) $e->getCode() === '23000') {
                return back()->withErrors([
                    'nama_lengkap' => 'Pegawai dengan nama, jabatan, dan divisi ini sudah terdaftar.',
                ])->withInput();
            }

            throw $e;
        }

        ActivityLog::record('create_employee', "Menambahkan pegawai BNN: {$employee->nama_lengkap} ({$employee->jabatan})");

        return back()->with('ok', "Data pegawai '{$employee->nama_lengkap}' berhasil ditambahkan.");
    }

    public function update(Request $request, Employee $employee)
    {
        $validated = $request->validate([
            'nama_lengkap' => ['required', 'string', 'min:3', 'max:150'],
            'jabatan' => ['required', 'string', 'max:150'],
            'divisi' => ['required', 'string', 'max:100'],
            'jenis_kelamin' => ['required', 'in:L,P'],
        ], [
            'nama_lengkap.required' => 'Nama lengkap wajib diisi.',
            'jabatan.required' => 'Jabatan wajib diisi.',
            'divisi.required' => 'Divisi wajib dipilih.',
            'jenis_kelamin.required' => 'Jenis kelamin wajib dipilih.',
        ]);

        try {
            $employee->update($validated);
        } catch (QueryException $e) {
            // Saat edit, nama bisa bentrok dengan pegawai lain -> unique constraint di DB.
            if ((string) $e->getCode() === '23000') {
                return back()->withErrors([
                    'nama_lengkap' => 'Pegawai dengan nama, jabatan, dan divisi ini sudah terdaftar.',
                ])->withInput();
            }

            throw $e;
        }

        ActivityLog::record('update_employee', "Memperbarui data pegawai: {$employee->nama_lengkap}");

        return back()->with('ok', "Data pegawai '{$employee->nama_lengkap}' berhasil diperbarui.");
    }

    public function destroy(Employee $employee)
    {
        $name = $employee->nama_lengkap;
        $employee->delete();

        ActivityLog::record('delete_employee', "Menghapus pegawai: {$name}");

        return back()->with('ok', "Data pegawai '{$name}' berhasil dihapus.");
    }

    public function bulkDestroy(Request $request)
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:employees,id'],
        ], [
            'ids.required' => 'Pilih minimal satu pegawai yang akan dihapus.',
            'ids.min' => 'Pilih minimal satu pegawai yang akan dihapus.',
        ]);

        $employees = Employee::whereIn('id', $validated['ids'])->get();

        $count = $employees->count();
        $names = $employees->pluck('nama_lengkap')->all();

        $employees->each->delete();

        ActivityLog::record(
            'delete_employee',
            "Menghapus {$count} pegawai sekaligus: " . implode(', ', $names)
        );

        // Pertahankan filter q/divisi, buang page agar tidak mendarat di halaman kosong
        $target = route('admin.employees.index', $request->except('page'));

        return redirect($target)->with('ok', "{$count} data pegawai berhasil dihapus.");
    }
}

