<?php

use App\Support\Phone;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * phone_key: the phone number reduced to its digits (0977 123 456 and +260977123456 both become 977123456),
 * so students can sign in with their number and sign-up can tell them they already have an account.
 * merged_into_id: a duplicate account that was merged points at the account that was kept, so its old email
 * and password still sign the person in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'phone_key')) {
                $table->string('phone_key', 20)->nullable()->after('phone')->index();
            }
            if (!Schema::hasColumn('users', 'merged_into_id')) {
                $table->unsignedInteger('merged_into_id')->nullable()->after('deleted_at');
            }
        });

        DB::table('users')->whereNotNull('phone')->orderBy('id')->select('id', 'phone')
            ->each(fn ($u) => DB::table('users')->where('id', $u->id)->update(['phone_key' => Phone::key($u->phone)]));
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['phone_key']);
            $table->dropColumn(['phone_key', 'merged_into_id']);
        });
    }
};
