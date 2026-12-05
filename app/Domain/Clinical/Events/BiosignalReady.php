<?php

namespace App\Domain\Clinical\Events;

use App\Models\BiosignalStudy;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class BiosignalReady implements ShouldBroadcast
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
        return 'biosignal.ready';
    }

    public function broadcastWith(): array
    {
        return [
            'study_id' => $this->study->id,
            'file_type' => $this->study->file_type,
            'specialty' => $this->study->specialty,
            'status' => 'ready',
            'original_filename' => $this->study->original_filename,
        ];
    }
}
