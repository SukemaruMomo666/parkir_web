<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AnprRecognitionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $hasImage = $this->capture && $this->capture->deleted_file_at === null;

        return [
            'id' => $this->id,
            'recognition_uuid' => $this->recognition_uuid,
            'vendor_id' => $this->vendor_id,
            'location_id' => $this->location_id,
            'gate_id' => $this->gate_id,
            'iot_device_id' => $this->iot_device_id,
            'anpr_capture_id' => $this->anpr_capture_id,
            'parking_session_id' => $this->parking_session_id,
            'vehicle_id' => $this->vehicle_id,
            'raw_plate' => $this->raw_plate,
            'normalized_plate' => $this->normalized_plate,
            'plate_key' => $this->plate_key,
            'pattern_valid' => (bool) $this->pattern_valid,
            'confidence_score' => $this->confidence_score !== null ? (float) $this->confidence_score : null,
            'confidence_tier' => $this->confidence_tier,
            'processing_status' => $this->processing_status?->value ?? $this->processing_status,
            'processing_time_ms' => $this->processing_time_ms,
            'provider_name' => $this->provider_name,
            'is_simulated' => (bool) $this->is_simulated,
            'review_status' => $this->review_status?->value ?? $this->review_status,
            'reviewed_by_user_id' => $this->reviewed_by_user_id,
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'review_notes' => $this->review_notes,
            'error_message' => $this->error_message,
            'image_url' => $hasImage ? url("/api/v1/anpr/recognitions/{$this->id}/image") : null,
            'location' => $this->whenLoaded('location', fn () => [
                'id' => $this->location->id,
                'code' => $this->location->code,
                'name' => $this->location->name,
            ]),
            'gate' => $this->whenLoaded('gate', fn () => [
                'id' => $this->gate->id,
                'code' => $this->gate->code,
                'name' => $this->gate->name,
                'direction' => $this->gate->direction,
            ]),
            'device' => $this->whenLoaded('iotDevice', fn () => [
                'id' => $this->iotDevice->id,
                'device_code' => $this->iotDevice->device_code,
                'device_name' => $this->iotDevice->device_name,
            ]),
            'capture' => $this->whenLoaded('capture', fn () => (new AnprCaptureResource($this->capture))->resolve($request)),
            'parking_session' => $this->whenLoaded('parkingSession', fn () => [
                'id' => $this->parkingSession->id,
                'session_code' => $this->parkingSession->session_code,
                'status' => $this->parkingSession->status?->value ?? $this->parkingSession->status,
                'plate_number' => $this->parkingSession->plate_number,
                'entered_at' => $this->parkingSession->entered_at?->toIso8601String(),
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
