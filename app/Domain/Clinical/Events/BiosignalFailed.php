<?php

namespace App\Domain\Clinical\Events;

use App\Models\BiosignalStudy;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class BiosignalFailed implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public readonly BiosignalStudy $study) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("patient.{$this->study->patient_id}.biosignals"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'biosignal.failed';
    }

    public function broadcastWith(): array
    {
        return [
            'study_id' => $this->study->id,
            'file_type' => $this->study->file_type,
            'status' => 'failed',
            'error_message' => $this->study->error_message,
        ];
    }
}
