<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            // Cegah baris kembar (mis. double-tap tombol Simpan) di level database.
            // Kombinasi 400 char utf8mb4 = 1600 byte, masih di bawah limit index InnoDB 3072 byte.
            $table->unique(['nama_lengkap', 'jabatan', 'divisi'], 'employees_identity_unique');
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropUnique('employees_identity_unique');
        });
    }
};
