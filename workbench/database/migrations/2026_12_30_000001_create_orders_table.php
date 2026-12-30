<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->string('customer');
            $table->string('product');
            $table->string('status');
            $table->decimal('total', 8, 2);
            $table->boolean('is_gift')->default(false);
            $table->date('ordered_on');
            $table->text('note')->nullable();
            $table->timestamps();
        });
    }
};
