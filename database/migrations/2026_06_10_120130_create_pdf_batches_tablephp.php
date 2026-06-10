<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pdf_batches', function (Blueprint $table) {
            $table->id();
            $table->string('dir_path');        // pdf_uploads/{uuid}
            $table->string('xlsx_path')->nullable(); // Excel出力パス
            $table->string('status')->default('uploaded'); // uploaded / done
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pdf_batches');
    }
};