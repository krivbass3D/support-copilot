<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Krivbass3d\SupportCopilot\Models\Conversation;

/**
 * The handoff contact e-mail is stored encrypted, so it cannot be searched.
 * A keyed hash (HMAC with the app key) of the normalised address makes
 * GDPR export / delete by e-mail possible without storing it in clear.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('support_copilot_conversations', function (Blueprint $table) {
            $table->char('contact_email_hash', 64)->nullable()->index();
        });

        DB::table('support_copilot_conversations')
            ->whereNotNull('contact_email')
            ->select(['id', 'contact_email'])
            ->orderBy('id')
            ->chunkById(500, function ($rows) {
                foreach ($rows as $row) {
                    try {
                        $email = Crypt::decryptString((string) $row->contact_email);
                    } catch (DecryptException) {
                        continue; // encrypted with an older key: cannot be matched
                    }

                    DB::table('support_copilot_conversations')
                        ->where('id', $row->id)
                        ->update(['contact_email_hash' => Conversation::hashEmail($email)]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('support_copilot_conversations', function (Blueprint $table) {
            $table->dropColumn('contact_email_hash');
        });
    }
};
