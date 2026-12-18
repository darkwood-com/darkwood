<?php

declare(strict_types=1);

namespace App\Infrastructure\Video\Rendering;

use function is_array;
use function is_string;

/**
 * Per-scene outcome for scene.mp4 rendering (distinct from scenario inclusion).
 */
final class SceneClipRenderReport
{
    public const string OUTCOME_SKIPPED_NOT_COMPLETED = 'skipped_scene_not_completed';

    public const string OUTCOME_SKIPPED_NO_USABLE_VIDEO = 'skipped_no_usable_video';

    public const string OUTCOME_SKIPPED_SCENE_MP4_NOT_USABLE = 'skipped_scene_mp4_not_usable';

    public const string OUTCOME_RENDERED_WITH_VOICE = 'rendered_with_voice';

    public const string OUTCOME_RENDERED_VIDEO_ONLY = 'rendered_video_only';

    public const string OUTCOME_SKIPPED_FFMPEG_FAILED = 'skipped_scene_ffmpeg_failed';

    /**
     * @param array<string, null|bool|float|int|string> $details
     */
    public function __construct(
        public string $sceneId,
        public int $sceneNumber,
        public string $outcome,
        public array $details = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'scene_id' => $this->sceneId,
            'scene_number' => $this->sceneNumber,
            'outcome' => $this->outcome,
            'details' => $this->details,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $details = $data['details'] ?? [];
        if (!is_array($details)) {
            $details = [];
        }

        return new self(
            is_string($data['scene_id'] ?? null) ? $data['scene_id'] : '',
            (int) ($data['scene_number'] ?? 0),
            is_string($data['outcome'] ?? null) ? $data['outcome'] : self::OUTCOME_SKIPPED_NOT_COMPLETED,
            $details,
        );
    }

    /**
     * Sorts in place by ascending scene number (matches scenario concat and rendering-summary ordering).
     *
     * @param list<self> $reports
     */
    public static function sortBySceneNumber(array &$reports): void
    {
        usort($reports, static fn (self $a, self $b): int => $a->sceneNumber <=> $b->sceneNumber);
    }
}
