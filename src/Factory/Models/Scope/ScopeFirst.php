<?php
namespace Clicalmani\Database\Factory\Models\Scope;

use Clicalmani\Database\Factory\Models\ModelInterface;
use Clicalmani\Database\Factory\Models\ScopeInterface;
use Clicalmani\Database\QueryInterface;
use stdClass;

class ScopeFirst implements ScopeInterface
{
    use AppliesSoftDeleteScope;

    public function __construct()
    {}

    public function apply(QueryInterface $query, ModelInterface $model): ?ModelInterface
    {
        $this->applySoftDeleteScope($model, $query);
        
        if ($row = $query->first()) {
            $key = $model->getKey();
            $instance = new $model($key->fromResult((array)$row)->toValue());

            // Hydrate from the row already fetched instead of reloading it by key.
            return $instance->hydrate((array)$row);
        }

        return null;
    }
}