<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('file_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('file_id')->constrained('files')->restrictOnDelete();
            $table->boolean('is_first_recorded')->default(false)->comment(
                'Set by the system, never changed. Marks the first version of the dataset that NDS recorded. '
                .'It does not mean v1, because earlier versions may exist outside NDS. '
                .'For a dataset that existed before version tracking, files_record is filled and the file is frozen.'
            );
            $table->boolean('is_older_version')->default(false);
            $table->string('version_name', 255)->nullable();

            $table->string('file_name', 255)->nullable();
            $table->string('file_path', 255)->nullable();
            $table->unsignedBigInteger('file_size')->nullable()->comment('File size in bytes');
            $table->string('mime_type', 255)->nullable();
            $table->char('checksum', 64)->nullable()->comment('SHA-256 of the whole file');
            $table->boolean('is_file_replaced')->default(false);

            $table->string('sender_first_name', 255)->nullable();
            $table->string('sender_last_name', 255)->nullable();
            $table->string('sender_email', 255)->nullable();
            $table->string('sender_organisation', 255)->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('received_at')->nullable();
            $table->text('email_text')->nullable();
            $table->text('change_notes')->nullable();

            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('uploaded_at')->nullable();

            $table->boolean('is_processed')->default(false);
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('processed_at')->nullable();
            $table->text('processing_notes')->nullable();
            $table->boolean('is_rejected')->default(false);
            $table->text('rejection_reason')->nullable();

            $table->jsonb('files_record')->nullable();
            $table->boolean('is_deleted')->default(false);
            $table->timestamps();

            $table->index('file_id');
            $table->index('checksum');
        });

        DB::statement('CREATE UNIQUE INDEX file_versions_one_first_recorded_per_file ON file_versions (file_id) WHERE is_first_recorded');
        DB::statement('CREATE UNIQUE INDEX file_versions_one_processed_per_file ON file_versions (file_id) WHERE is_processed');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('file_versions');
    }
};
