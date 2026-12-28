<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const WITH_DAPUR = ['owner_makanan', 'owner_minuman', 'admin', 'dapur'];

    private const WITHOUT_DAPUR = ['owner_makanan', 'owner_minuman', 'admin'];

    /**
     * Add 'dapur' (kitchen / KDS) to the users.role ENUM.
     */
    public function up(): void
    {
        $this->setRoles(self::WITH_DAPUR);
    }

    public function down(): void
    {
        // Narrowing the enum would reject existing kitchen accounts.
        DB::table('users')->where('role', 'dapur')->update(['role' => 'admin']);

        $this->setRoles(self::WITHOUT_DAPUR);
    }

    /**
     * MySQL keeps its original raw DDL (identical to what already ran in
     * production). Other drivers, SQLite in the test suite, rebuild the column
     * through the schema builder, which re-creates its CHECK constraint.
     *
     * @param  list<string>  $roles
     */
    private function setRoles(array $roles): void
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $list = implode(',', array_map(fn ($role) => "'{$role}'", $roles));
            DB::statement("ALTER TABLE `users` MODIFY COLUMN `role` ENUM({$list}) NOT NULL DEFAULT 'admin'");

            return;
        }

        if ($driver === 'pgsql') {
            $list = implode(',', array_map(fn ($role) => "'{$role}'::character varying", $roles));
            DB::statement('ALTER TABLE "users" DROP CONSTRAINT IF EXISTS "users_role_check"');
            DB::statement("ALTER TABLE \"users\" ADD CONSTRAINT \"users_role_check\" CHECK (\"role\"::text = ANY (ARRAY[{$list}]::text[]))");
            DB::statement('ALTER TABLE "users" ALTER COLUMN "role" SET DEFAULT \'admin\'');

            return;
        }

        Schema::table('users', function (Blueprint $table) use ($roles) {
            $table->enum('role', $roles)->default('admin')->change();
        });
    }
};
