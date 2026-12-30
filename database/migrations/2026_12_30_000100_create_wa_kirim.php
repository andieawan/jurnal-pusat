<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Antrean WhatsApp otomatis ke wali murid (lewat gateway sendiri). Satu baris per siswa per tanggal. Aman diulang. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('wa_kirim')) {
            return;
        }
        Schema::create('wa_kirim', function (Blueprint $t) {
            $t->id();
            $t->integer('student_id');
            $t->integer('class_id');
            $t->string('tanggal', 10);
            $t->string('status_absen', 1);
            $t->string('telp', 20);
            $t->text('pesan');
            $t->string('status', 10)->default('antre');      // antre | terkirim | gagal
            $t->unsignedTinyInteger('percobaan')->default(0);
            $t->string('galat', 300)->nullable();
            $t->integer('oleh')->nullable();
            $t->string('dibuat', 32);
            $t->string('terkirim_pada', 32)->nullable();
            $t->unique(['student_id', 'tanggal']);
            $t->index(['status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wa_kirim');
    }
};
