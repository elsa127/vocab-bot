<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Telegram\Bot\Laravel\Facades\Telegram;
use App\Models\TelegramUser;
use App\Models\QuizSession;
use App\Models\QuizQuestion;

class TelegramBotController extends Controller
{
    public function handleWebhook(Request $request)
    {
        $update = Telegram::getWebhookUpdate();
        $message = $update->getMessage();

        // Tangani klik tombol inline keyboard (jawaban kuis)
        if (!$message) {
            $callbackQuery = $update->getCallbackQuery();
            if ($callbackQuery) {
                $this->handleCallbackQuery($callbackQuery);
            }
            return response('OK', 200);
        }

        $chatId = $message->getChat()->getId();
        $text = $message->getText();

        // Catat atau ambil data user
        $user = TelegramUser::firstOrCreate(
            ['chat_id' => $chatId],
            [
                'username' => $message->getChat()->getUsername(),
                'first_name' => $message->getChat()->getFirstName(),
                'state' => 'idle'
            ]
        );

        if ($text === '/start') {
            Telegram::sendMessage([
                'chat_id' => $chatId,
                'text' => "Halo {$user->first_name}! Saya adalah Vocab Bot 🤖.\nSaya akan mengirimkan 20 vocabulary baru setiap hari.\n\nGunakan perintah /quiz untuk memulai kuis hafalan hari ini!"
            ]);
        } elseif ($text === '/quiz') {
            $this->startQuiz($user);
        }

        return response('OK', 200);
    }

    private function startQuiz(TelegramUser $user)
    {
        $today = now()->toDateString();
        $dailyVocabs = $user->dailyVocabs()->whereDate('sent_date', $today)->with('vocabulary')->get();

        if ($dailyVocabs->isEmpty()) {
            Telegram::sendMessage([
                'chat_id' => $user->chat_id,
                'text' => "Kamu belum menerima vocabulary hari ini. Tunggu pesan harian ya!"
            ]);
            return;
        }

        // Nonaktifkan sesi kuis yang berjalan sebelumnya (jika ada)
        $user->quizSessions()->update(['is_active' => false]);

        $session = $user->quizSessions()->create([
            'quiz_date' => $today,
            'is_active' => true,
        ]);

        // Siapkan pertanyaan dan kunci jawaban acak
        foreach ($dailyVocabs as $dv) {
            $vocab = $dv->vocabulary;
            $otherVocabs = $dailyVocabs->where('vocabulary_id', '!=', $vocab->id);
            
            $wrongVocabs = collect();
            if ($otherVocabs->isNotEmpty()) {
                $wrongVocabs = $otherVocabs->random(min(3, $otherVocabs->count()));
            }
            
            $options = $wrongVocabs->map(function($v) {
                return $v->vocabulary->definition;
            })->push($vocab->definition)->shuffle();

            $session->questions()->create([
                'vocabulary_id' => $vocab->id,
                'options' => $options->values()->all(),
                'answer_index' => $options->search($vocab->definition),
            ]);
        }

        $this->sendNextQuestion($user, $session);
    }

    private function sendNextQuestion(TelegramUser $user, QuizSession $session)
    {
        $question = $session->questions()->orderBy('id')->skip($session->current_question_index)->first();

        if (!$question) {
            $session->update(['is_active' => false]);
            Telegram::sendMessage([
                'chat_id' => $user->chat_id,
                'text' => "Kuis selesai! Skor kamu hari ini: <b>{$session->score}</b> / {$session->questions()->count()} 🎉",
                'parse_mode' => 'HTML'
            ]);
            
            // Tambahkan ke total skor user
            $user->increment('score', $session->score);
            return;
        }

        $keyboard = [];
        $letters = ['A', 'B', 'C', 'D'];
        $optionsText = "";
        
        foreach ($question->options as $index => $option) {
            $keyboard[][] = ['text' => $letters[$index], 'callback_data' => "quiz_{$session->id}_{$question->id}_{$index}"];
            $optionsText .= "{$letters[$index]}. " . htmlspecialchars($option) . "\n";
        }

        Telegram::sendMessage([
            'chat_id' => $user->chat_id,
            'text' => "Apa definisi bahasa inggris dari kata: <b>" . htmlspecialchars($question->vocabulary->word) . "</b>?\n\n{$optionsText}",
            'parse_mode' => 'HTML',
            'reply_markup' => json_encode(['inline_keyboard' => $keyboard])
        ]);
    }

    private function handleCallbackQuery($callbackQuery)
    {
        $data = $callbackQuery->getData();
        $chatId = $callbackQuery->getMessage()->getChat()->getId();
        
        if (str_starts_with($data, 'quiz_')) {
            $parts = explode('_', $data);
            $sessionId = $parts[1];
            $questionId = $parts[2];
            $answerIndex = (int) $parts[3];

            $session = QuizSession::find($sessionId);
            $question = QuizQuestion::find($questionId);

            if (!$session || !$session->is_active) {
                Telegram::answerCallbackQuery([
                    'callback_query_id' => $callbackQuery->getId(),
                    'text' => 'Kuis ini sudah berakhir.',
                ]);
                return;
            }

            // Cegah user klik berkali-kali pada soal yang sama
            if ($question->is_correct !== null) {
                Telegram::answerCallbackQuery([
                    'callback_query_id' => $callbackQuery->getId(),
                    'text' => 'Kamu sudah menjawab soal ini.',
                ]);
                return;
            }

            $isCorrect = $question->answer_index === $answerIndex;
            $question->update(['is_correct' => $isCorrect]);

            $letters = ['A', 'B', 'C', 'D'];
            if ($isCorrect) {
                $session->increment('score');
                $text = "Jawabanmu Benar! ✅";
            } else {
                $text = "Jawabanmu Salah! ❌\nJawaban yang benar: {$letters[$question->answer_index]}";
            }

            // Kirim feedback kepada user
            Telegram::sendMessage([
                'chat_id' => $chatId,
                'text' => $text,
            ]);

            // Pindah ke soal selanjutnya
            $session->increment('current_question_index');
            $user = TelegramUser::where('chat_id', $chatId)->first();
            $this->sendNextQuestion($user, $session);
            
            // Hilangkan status loading di tombol inline bot
            Telegram::answerCallbackQuery([
                'callback_query_id' => $callbackQuery->getId(),
            ]);
        }
    }
}
