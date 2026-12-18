<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $table): void {
            // Null means "use the installation's default" (config/portal.php),
            // so changing that default moves every workspace that never set
            // its own limit instead of leaving them on a copied value.
            $table->unsignedInteger('monthly_question_limit')->nullable()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('workspaces', function (Blueprint $table): void {
            $table->dropColumn('monthly_question_limit');
        });
    }
};
