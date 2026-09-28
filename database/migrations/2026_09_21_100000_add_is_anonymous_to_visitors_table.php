<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Visitors who declined analytics consent are counted through a
        // per-day anonymous visitor (uuid = daily salted hash, no IP/UA/
        // fingerprint stored). Those rows are pruned after a few days, so
        // the visits that point at them must survive the delete.
        Schema::table('visitors', function (Blueprint $table) {
            $table->boolean('is_anonymous')->default(false)->index();
        });

        // Some environments (production) have no FK on visits.visitor_id at all;
        // keep whatever state exists, only making the column nullable.
        $hadForeign = $this->hasVisitorForeign();

        if ($hadForeign) {
            Schema::table('visits', fn (Blueprint $table) => $table->dropForeign(['visitor_id']));
        }

        Schema::table('visits', function (Blueprint $table) {
            $table->unsignedBigInteger('visitor_id')->nullable()->change();
        });

        if ($hadForeign) {
            Schema::table('visits', fn (Blueprint $table) => $table->foreign('visitor_id')->references('id')->on('visitors')->nullOnDelete());
        }
    }

    private function hasVisitorForeign(): bool
    {
        foreach (Schema::getForeignKeys('visits') as $foreign) {
            if ($foreign['columns'] === ['visitor_id']) {
                return true;
            }
        }

        return false;
    }

    public function down(): void
    {
        $hadForeign = $this->hasVisitorForeign();

        if ($hadForeign) {
            Schema::table('visits', fn (Blueprint $table) => $table->dropForeign(['visitor_id']));
        }

        // Rows detached by the anonymous-visitor prune can't satisfy NOT NULL.
        DB::table('visits')->whereNull('visitor_id')->delete();

        Schema::table('visits', function (Blueprint $table) {
            $table->unsignedBigInteger('visitor_id')->nullable(false)->change();
        });

        if ($hadForeign) {
            Schema::table('visits', fn (Blueprint $table) => $table->foreign('visitor_id')->references('id')->on('visitors')->cascadeOnDelete());
        }

        Schema::table('visitors', function (Blueprint $table) {
            $table->dropColumn('is_anonymous');
        });
    }
};
