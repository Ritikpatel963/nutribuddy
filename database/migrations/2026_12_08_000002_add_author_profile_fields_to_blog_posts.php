<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('blog_posts', function (Blueprint $table) {
            if (! Schema::hasColumn('blog_posts', 'author_bio')) {
                $table->text('author_bio')->nullable()->after('author_name');
            }
            if (! Schema::hasColumn('blog_posts', 'author_image')) {
                $table->string('author_image', 255)->nullable()->after('author_bio');
            }
        });
    }

    public function down(): void
    {
        Schema::table('blog_posts', function (Blueprint $table) {
            $dropColumns = array_values(array_filter([
                Schema::hasColumn('blog_posts', 'author_image') ? 'author_image' : null,
                Schema::hasColumn('blog_posts', 'author_bio') ? 'author_bio' : null,
            ]));

            if ($dropColumns !== []) {
                $table->dropColumn($dropColumns);
            }
        });
    }
};
