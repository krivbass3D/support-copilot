<?php

namespace Krivbass3d\SupportCopilot\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A retrievable piece of knowledge. The embedding is stored as a pgvector
 * literal ("[0.1,0.2,…]") and hidden from array output.
 *
 * @property int $id
 * @property string $source
 * @property string $source_key
 * @property string $locale
 * @property int $position
 * @property string $title
 * @property string|null $url
 * @property string $content
 * @property string $keywords
 * @property array<string, mixed> $metadata
 * @property string $content_hash
 * @property string|null $embedding
 * @property string|null $embedding_model
 * @property string $ts_config
 */
class Chunk extends Model
{
    protected $table = 'support_copilot_chunks';

    protected $guarded = ['id', 'fts'];

    protected $hidden = ['embedding', 'fts'];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'metadata' => 'array',
        ];
    }

    /**
     * @param  list<float>  $vector
     */
    public static function vectorLiteral(array $vector): string
    {
        return '['.implode(',', array_map(fn (float|int $value) => (string) (float) $value, $vector)).']';
    }
}
