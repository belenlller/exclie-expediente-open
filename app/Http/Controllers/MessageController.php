<?php

namespace App\Http\Controllers;

use App\Models\Message;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class MessageController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Messages/Index');
    }

    public function store(Request $request)
    {
        $request->validate([
            'body' => ['required', 'string'],
            'subject' => ['nullable', 'string', 'max:255'],
            'receiver_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        $sender = Auth::user();
        abort_unless($sender, 401);

        // Basic safety: don't allow sending to self.
        if ((int) $request->receiver_id === (int) $sender->id) {
            return back()->with('error', 'No puedes enviarte mensajes a ti mismo.');
        }

        // Ensure receiver exists (exists rule already validates).
        $receiver = User::query()->find((int) $request->receiver_id);
        if (! $receiver) {
            return back()->with('error', 'Destinatario no encontrado.');
        }

        Message::create([
            'sender_id' => $sender->id,
            'receiver_id' => $receiver->id,
            'subject' => $request->subject,
            'body' => $request->body,
        ]);

        return back()->with('success', 'Mensaje enviado correctamente.');
    }
}
