<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\TelegramUser;
use App\Models\Vocabulary;
use App\Models\DailyVocab;
use Telegram\Bot\Laravel\Facades\Telegram;
use Illuminate\Support\Facades\Http;

class SendDailyVocab extends Command
{
    protected $signature = 'vocab:send-daily';
    protected $description = 'Fetch and send daily vocabularies to all users';

    public function handle()
    {
        $users = TelegramUser::all();
        if ($users->isEmpty()) {
            $this->info('No users found.');
            return;
        }

        $this->info('Fetching random words...');
        // Meminta lebih banyak kata cadangan (karena tidak semua kata valid di Dictionary API)
        $words = $this->getRandomWords(50);
        $vocabs = [];

        foreach ($words as $word) {
            $vocab = $this->fetchAndSaveVocab($word);
            if ($vocab) {
                $vocabs[] = $vocab;
            }
            if (count($vocabs) >= 20) {
                break;
            }
        }

        if (empty($vocabs)) {
            $this->error('Failed to fetch valid vocabularies today.');
            return;
        }

        $this->info('Sending vocabularies to users...');
        $today = now()->toDateString();

        foreach ($users as $user) {
            $chunks = [];
            $currentChunk = "📚 <b>Daily Vocabulary</b> 📚\n\nBerikut kata-kata baru untuk dipelajari hari ini:\n\n";

            foreach ($vocabs as $index => $vocab) {
                $wordText = ($index + 1) . ". <b>" . htmlspecialchars($vocab->word) . "</b> (" . htmlspecialchars($vocab->part_of_speech ?? '-') . ")\n" .
                            "🗣️ " . htmlspecialchars($vocab->phonetic ?? '-') . "\n" .
                            "📖 " . htmlspecialchars($vocab->definition) . "\n" .
                            ($vocab->example ? "📝 <i>" . htmlspecialchars($vocab->example) . "</i>\n" : "") . "\n";
                
                // Cek agar tidak melebihi batas ~4000 karakter per pesan Telegram
                if (mb_strlen($currentChunk . $wordText) > 4000) {
                    $chunks[] = $currentChunk;
                    $currentChunk = $wordText;
                } else {
                    $currentChunk .= $wordText;
                }

                DailyVocab::firstOrCreate([
                    'telegram_user_id' => $user->id,
                    'vocabulary_id' => $vocab->id,
                    'sent_date' => $today,
                ]);
            }

            $currentChunk .= "Gunakan perintah /quiz untuk menguji hafalanmu hari ini!";
            $chunks[] = $currentChunk;

            foreach ($chunks as $chunk) {
                Telegram::sendMessage([
                    'chat_id' => $user->chat_id,
                    'text' => $chunk,
                    'parse_mode' => 'HTML'
                ]);
            }
        }

        $this->info('Successfully sent daily vocabularies.');
    }

    private function getRandomWords($count)
    {
        $response = Http::get("https://random-word-api.herokuapp.com/word?number={$count}");
        return $response->json() ?? [];
    }

    private function fetchAndSaveVocab($word)
    {
        $existing = Vocabulary::where('word', $word)->first();
        if ($existing) return $existing;

        $response = Http::get("https://api.dictionaryapi.dev/api/v2/entries/en/{$word}");
        
        if ($response->successful()) {
            $data = $response->json()[0] ?? null;
            if ($data) {
                $meaning = $data['meanings'][0] ?? null;
                $def = $meaning['definitions'][0] ?? null;

                // Cek kalau API memiliki definisi yang valid
                if ($def && isset($def['definition'])) {
                    return Vocabulary::create([
                        'word' => $data['word'],
                        'phonetic' => $data['phonetics'][0]['text'] ?? $data['phonetic'] ?? null,
                        'part_of_speech' => $meaning['partOfSpeech'] ?? null,
                        'definition' => $def['definition'],
                        'example' => $def['example'] ?? null,
                    ]);
                }
            }
        }
        return null;
    }
}