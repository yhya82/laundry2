<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How many pieces of the item a damage report covers (e.g. 2 of the 3
 * kaftans on the order). Existing reports were always about one piece.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('damage_records', function (Blueprint $table) {
            $table->unsignedSmallInteger('quantity')->default(1)->after('item_description');
        });
    }

    public function down(): void
    {
        Schema::table('damage_records', function (Blueprint $table) {
            $table->dropColumn('quantity');
        });
    }
};
