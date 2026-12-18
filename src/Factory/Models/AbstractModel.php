<?php
namespace Clicalmani\Database\Factory\Models;

use Clicalmani\Core\Collection\CollectionInterface;
use Clicalmani\Database\DBQuery;
use Clicalmani\Database\Factory\Entity;
use Clicalmani\Core\Exceptions\ModelException;
use Clicalmani\Core\Support\Facades\DB;
use Clicalmani\Core\Support\Facades\Str;

/**
 * Class AbstractModel
 * 
 * @package Clicalmani\Core
 * @author @clicalmani
 */
abstract class AbstractModel implements Joinable
{
    /**
     * Database connection
     * 
     * @var string Connection name
     */
    protected $connection;

    /**
     * Primary key value
     * 
     * @var string|array
     */
    protected $id;

    /**
     * DBQuery object
     * 
     * @var \Clicalmani\Database\DBQuery
     */
    protected $query;

    /**
     * Model table
     * 
     * @var string Table name
     */
    protected string $table;

    /**
     * Default attributes.
     * 
     * @var array
     */
    protected array $attributes = [];

    /**
     * Model entity
     * 
     * @var \Clicalmani\Database\Factory\Entity
     */
    protected string $entity;
    
    /**
     * Table primary key
     * 
     * @var string|array Primary key
     */
    protected string|array $primaryKey;

    /**
     * Hidden attributes.
     * 
     * @var string[]
     */
    protected array $hidden = [];

    /**
     * Fillable attributes
     * 
     * @var string[]
     */
    protected array $fillable = [];

    /**
     * Guarded attributes
     * 
     * @var string[]
     */
    protected array $guarded = [];

    /**
     * Lock state
     * 
     * @var bool
     */
    protected $locked = false;

    /**
     * Date attributes
     * 
     * @var string[]
     */
    protected $dates = [];

    /**
     * Handle SQL IGNORE
     * 
     * @var bool Default to false
     */
    protected $insert_ignore = false;

    /**
     * Handle SQL DISTINCT 
     * 
     * @var bool Default to false
     */
    protected $distinct = false;

    /**
     * Enable pagination
     * 
     * @var bool Default to false
     */
    protected $calc_found_rows = false;

    protected string $softDeleteMode = 'default';

    /**
     * Event handlers
     * 
     * @var array<string, callable>
     */
    protected $eventHandlers = [];

    /**
     * Dispatch custom events
     * 
     * @var array<string, callable|string>
     */
    protected $dispatchesEvents = [];

    /**
     * Events observers
     * 
     * @var string[]
     */
    protected $observers = [];

    /**
     * With relationships
     * 
     * @var string[]
     */
    protected array $with = [];

    /**
     * Store loaded relations
	 * 
	 * @var array<string, object|null>
     */
    protected array $relations = [];

    /**
	 * Pivot data
	 * 
	 * @var array
	 */
	protected array $pivot = [];

    /**
     * Model entity single instance
     * 
     * @var \Clicalmani\Database\Factory\Entity
     */
    protected $entityInstance;

    /**
     * Auto cast attributes
     * 
     * @var bool
     */
    protected bool $autoCast = true;

    /**
     * Keep attributes fresh
     * 
     * @var array
     */
    protected array $asFresh = [];

    /**
     * Fesh attributes prefix
     * 
     * @var string
     */
    protected string $asFreshPrefix = 'fresh_';

    /**
     * Register model events
     * 
     * @return void
     */
    protected abstract function booted() : void;

    /**
     * Resolve route binding.
     * 
     * @return static|null
     */
    protected abstract function resolveRouteBinding(mixed $value, ?string $field = null) : ?self;
    
    /**
     * Emit event
     * 
     * @param string $event Event name
     * @param mixed $data Event data
     * @return void
     */
    abstract protected function emit(string $event, mixed $data = null) : void;

    /**
     * Constructor
     * 
     * @param array|string|null $id
     */
    public function __construct(array|string|null $id = null)
    {
        $this->id    = $id;
        $this->query = new DBQuery;

        $this->query->set('tables', [$this->table]);

        if ($id) $this->query->where("{$this->getTable()->alias()}.{$this->getKey()->scalarName()} = ?", [$id]);

        if ( isset($this->connection) ) {
            $this->query->set('connection', $this->connection);
        }

        $this->getEntity();

        /**
         * Register model events.
         */
        $this->booted();

        /**
         * Register observers
         */
        foreach ($this->observers as $observer) {
            $observer = new $observer;
            if ( method_exists($observer, 'observe') ) {
                $observer->observe($this);
            } else {
                throw new ModelException(
                    sprintf("Observer %s must inherit from % class.", $observer::class, \Clicalmani\Database\Events\EventObserver::class),
                );
            }
        }
    }

    public function getKey() : Key
    {
        return $this->id ? Key::fromValue($this->id, $this->primaryKey)
                    ->withAlias(Table::from($this->table)->alias()): 
                        Key::fromName($this->primaryKey, Table::from($this->table)->alias());
    }

    /**
     * Return the model table name
     * 
     * @return Table
     */
    public function getTable() : Table
    {
        return Table::from($this->table);
    }

    /**
     * Enable lock state
     * 
     * @return void
     */
    protected function lock(?string $type = 'WRITE', ?bool $disable_keys = false) : void
    {
        $this->locked = DB::table($this->table)->lock($type, $disable_keys);
    }

    /**
     * Disable lock state
     * 
     * @return void
     */
    protected function unlock(?bool $enable_keys = false) : void
    {
        $this->locked = !DB::table($this->table)->unlock($enable_keys);
    }

    /**
     * Verify lock state
     * 
     * @return bool
     */
    protected function isLocked() : bool
    {
        return $this->locked;
    }

    /**
     * Verify if model is defined
     * 
     * @return bool
     */
    public function exists() : bool
    {
        return $this->id && $this->primaryKey;
    }

    /**
     * Get model manupulated data
     * 
     * @return array
     */
    protected function getData() : array
    {
        $in = [];
        $out = [];

        $entity = $this->getEntity();
        
        foreach ($entity->getAttributes() as $attribute) {
            $name = $attribute->name;

            // Escape none fillable attributes for update
            if ( FALSE === $attribute->isFillable() && $entity->isUpdating($name) ) continue;
            
            // Nullify entry value if not defined
            $value = !$attribute->isNull() ? $attribute->value: null;
            
            if ( $entity->isWriting($name) ) $in[$name] = $value;
            elseif ( $entity->isUpdating($name) ) $out[$name] = $value;
            elseif ( $entity->getAccess() === Entity::ADD_RECORD ) {
                // Column defaults only apply on insert. Injecting them on update
                // overwrote untouched columns with the entity's property defaults.
                $defaultValue = $entity->getPropertyDefaultValue($name);
                if (!$defaultValue) continue;
                $in[$name] = $defaultValue;
            }
        }
        
        if ( $in ) return ['in' => $in];
        if ( $out ) return ['out' => $out];

        return [];
    }

    /**
     * Query getter
     * 
     * @return \Clicalmani\Database\DBQuery
     */
    public function getQuery()
    {
        return $this->query;
    }

    /**
     * Alias of getQuery
     * 
     * @return \Clicalmani\Database\DBQuery
     */
    public function newQuery()
    {
        return $this->getQuery();
    }

    /**
     * Get model entity
     * 
     * @return \Clicalmani\Database\Factory\Entity
     */
    public function getEntity()
    {
        if ($this->entityInstance) return $this->entityInstance;
        $entity = new $this->entity;
        $entity->setModel($this);
        $this->entityInstance = $entity;
        return $entity;
    }

    /**
     * Fillable getter
     * 
     * @return string[]
     */
    public function getFillableAttributes() : array
    {
        return $this->fillable;
    }

    /**
     * Hidden getter
     * 
     * @return string[]
     */
    public function getHiddenAttributes() : array
    {
        return $this->hidden;
    }

    /**
     * Default attributes getter
     * 
     * @return array
     */
    public function getDefaultAttributes() : array
    {
        return $this->attributes;
    }

    public function getAsFreshAttributes() : array
    {
        return $this->asFresh;
    }

    public function getAsFreshPrefix() : string
    {
        return $this->asFreshPrefix;
    }

    /**
     * Get attribute default value
     * 
     * @param string $name
     * @return string
     */
    public function getDefault(string $name) : mixed
    {
        return $this->attributes[$name] ?? null;
    }

    public function join(string|\Closure|Elegant $model, ?\Closure $callback = null): self
    {
        if (is_string($model)) {
            /** @var \Clicalmani\Database\Factory\Models\Elegant */
            $model = new $model;
        }

        if ($model instanceof \Closure) $this->query->join($model);
        else $this->query->join($model->getTable()->withAlias(), $callback);
        
        return $this;
    }

    protected function __join(Elegant|string $model, ?string $foreign_key = null, ?string $original_key = null, ?string $type = 'LEFT', ?string $operator = '=') : self 
    {
        if (is_string($model)) {
            /** @var Elegant */
            $model = new $model;
        }
        
        $table = $model->getTable()->withAlias();
        
        /**
         * Duplicate joints
         * 
         * If table is already joint, the first joint will be maintained
         */
        $joints = $this->query->getParam('join');
        
        if ( $joints ) {
            foreach ($joints as $joint) {
                if (@ $joint['table'] == $table) { // Table already joint
                    return $this;
                }
            }
        }

        [$fkKey, $pkKey] = Key::guessRelationship(
            $foreign_key, 
            $original_key, 
            $this->getTable()->alias(), 
            Str::singularize($this->getTable()->name()),
            $model ? $model->getTable()->alias(): null,
            $model ? Str::singularize($model->getTable()->name()): null
        );
        
        $type = ucfirst(strtolower($type));

        if ($type === 'Cross') $this->query->{'join' . $type}($table);
        else $this->query->{'join' . $type}($table, $fkKey->scalarName(true), $pkKey->scalarName(true), $operator);

        return $this;
    }

    public function leftJoin(Elegant|string $model, ?string $foreign_key = null, ?string $original_key = null, ?string $operator = '='): static
    {
        return $this->__join($model, $foreign_key, $original_key, 'LEFT', $operator);
    }

    public function rightJoin(Elegant|string $model, ?string $foreign_key = null, ?string $original_key = null, ?string $operator = '='): static
    {
        return $this->__join($model, $foreign_key, $original_key, 'RIGHT', $operator);
    }

    public function innerJoin(Elegant|string $model, ?string $foreign_key = null, ?string $original_key = null, ?string $operator = '='): static
    {
        return $this->__join($model, $foreign_key, $original_key, 'INNER', $operator);
    }

    public function crossJoin(Elegant|string $model): static
    {
        return $this->__join($model, null, null, 'CROSS');
    }

    /**
     * Enable or disable auto-cast
     * 
     * @param ?bool $state
     * @return bool
     */
    public function autoCast(?bool $state = null) : bool
    {
        if (null !== $state) return $this->autoCast = $state;
        return $this->autoCast;
    }

    /**
     * Resolve route binding using a callback.
     * 
     * @param \Closure $callback
     * @return void
     */
    public static function resolveRouteBindingUsing(\Closure $callback) : void
    {
        \App\Providers\RouteServiceProvider::routeBindingCallback($callback);
    }

    /**
     * Protect attributes from mass assignment
     * 
     * @param array &$attributes
     * @throws \Clicalmani\Database\Exceptions\MassAssignmentException
     * @return void
     */
    protected function discardGuardedAttributes(array &$attributes) : void
    {
        $keys = array_keys($attributes);
        $attributes_discarded = false;
        
        if ( $this->guarded ) {
            $arr = array_diff($keys, $this->guarded);
            $attributes_discarded = true;
        } elseif ( $this->fillable ) {
            $arr = array_intersect($keys, $this->fillable);
            $attributes_discarded = true;
        }

        if ( !empty($arr) ) {
            foreach ($arr as $key) {
                if ( !array_key_exists($key, $attributes) ) unset($attributes[$key]);
            }
        }
        
        if (TRUE === $attributes_discarded && app()->config->database('prevent_silent_discard_attribute')) {
            $class = self::class;
            throw new \Clicalmani\Database\Exceptions\MassAssignmentException(
                sprintf("Trying to mass assign $class while in mass assignment preventing mode")
            );
        }
    }

    /**
     * Prevent silent discard attribute setting
     * 
     * @return void
     */
    public static function preventSilentlyDiscardingAttributes() : void
    {
        app()->config->set('database.prevent_silent_discard_attribute', true);
    }

    /**
     * @param string $name 
     * @return mixed
     */
    public function __get(string $name) : mixed
    {
        // ── Relationship hydrated data ──────────────────────────────────────────────────────
        if ($name === '__elegant_cached_data__') {
            return $this->attributes;
        }

        // ── Relation Call ─────────────────────────────────
        // Relationship exists
        if ( array_key_exists($name, $this->relations) ) {
            $rel = $this->relations[$name];
            return $rel instanceof CollectionInterface ? $rel->all() : $rel;
        }

        // When a relation is called as an attribute.
        if ( method_exists($this, $name) ) {
            $relation = $this->{$name}();
            if ( is_subclass_of($relation, \Clicalmani\Database\Factory\Models\Relations\Relationship::class) ) {
                $rel = $relation->get();
                return $rel instanceof CollectionInterface ? $rel->all() : $rel;
            }
        }
        
        $entity = $this->getEntity();

        // Reading an attribute must not alter the pending write state.
        $attribute = $entity->getAttribute($name); // ── Column Attribute ───────────
        
        // ── Custom Attribute ──────────────────────────────────────────────────
        if ( $attribute->isCustom() ) {
            return $entity->resolveCustomAttribute($name);
        }
        
        // ── Fresh Attributes ──────────────────────────────────────────────────────
        if (str_starts_with($name, $this->asFreshPrefix)) {
            $name = str_replace($this->asFreshPrefix, '', $name);
            if (in_array($name, $this->asFresh)) {
                return ($this)()->first()?->$name ?? null;
            }
        }
        
        try {
            $value = $attribute->value;

            // ── Unsaved Model Default ─────────────────────────────────────────
            // A model not yet persisted exposes its entity property default,
            // matching what an insert would write.
            if ( null === $value && false === $this->exists() && property_exists($entity, $name) ) {
                $default = $entity->getPropertyDefaultValue($name);
                if ( null !== $default ) return $default;
            }
            
            // ── Auto-Cast + Format ─────────────────────────────────────────────
            // A falsy value (0, '', false, '0') is still a hydrated value.
            // The cache only holds stored values, so cast the raw entry, then
            // apply the declared formatter: reading an attribute goes through
            // the same output pipeline as jsonSerialize. Attributes without a
            // formatter keep their typed value (DateTime, int, float...).
            if ($value !== null) {
                return $entity->formatAttributeValue(
                    $name,
                    $entity->castAttributeValue($name, $entity->getRawAttributeValue($name) ?? $value)
                );
            }
            
            // ── Default Value ──────────────────────────────────────────────────────
            if ( $attribute->isDefault() ) {
                return $attribute->getDefault();
            }
            
            // ── Data Hydaration ───────────────────────────────
            return $this->attributes[$name] ?? null;
        } catch (\PDOException $e) {
            return null;
        } catch (\Exception $e) {
            return $attribute->value;
        }
    }

    /**
     * @param string $attribute
     * @param mixed $value
     * @return void
     */
    public function __set(string $name, mixed $value) : void
    {
        // ── Model Entity ──────────────────────────────────────────────────────
        $entity = $this->getEntity();
        $found  = false;
        
        /**
         * If column does not exist we keep it as an additional data.
         * So that we can hydrate the model with external data.
         */
        if (!$this->attributeExists($name)) {
            $this->attributes[$name] = $value;
            return;
        }
        
        // Seach for the attribute
        foreach ($entity->getAttributes() as $attribute) {
            if ($attribute->name == $name) {
                $found = true;
                break;
            }
        }
        
        if (false !== $found) {
            if ( $this->id && $this->primaryKey ) {
                $entity->setAccess(Entity::UPDATE_RECORD);  // Update a table row
            } else {
                $entity->setAccess(Entity::ADD_RECORD);     // Create a table row
            }
            
            $entity->setProperty($name, $value);            // Set the entity property value

        } else {
            $error = sprintf("Error: can not update or insert new record on table %s", $this->table);
            throw new ModelException($error, ModelException::ERROR_3060);
        }
    }

    /**
     * @param string $name
     * @return bool
     */
    public function __isset(string $name) : bool
    {
        // ── Hydrated Relation ─────────────────────────────────────────────
        if (array_key_exists($name, $this->relations)) {
            return $this->relations[$name] !== null;
        }

        // ── Additional Data ───────────────────────────────────────────────
        // Name is not a table column, it only lives in the attributes bag.
        if (!$this->attributeExists($name)) {
            return isset($this->attributes[$name]);
        }

        // ── Column Attribute ──────────────────────────────────────────────
        // Read through __get(). Calling isset() here would recurse back into
        // this method and PHP's magic method guard would answer false.
        return $this->{$name} !== null;
    }

    /**
     * @param string $name
     * @return void
     */
    public function __unset(string $name) : void
    {
        unset($this->relations[$name], $this->attributes[$name]);
    }

    /**
     * @return bool
     */
    public function usesSoftDeletes(): bool
    {
        return method_exists($this, 'trashed');
    }

    /**
     * Verify if an attribute exists
     * 
     * @param string $name Attribute name
     * @return bool
     */
    public function attributeExists(string $name): bool
    {
        return $this->entityInstance->attributeExists($name);
    }

    public function setSoftDeleteMode(string $mode): self
    {
        $this->softDeleteMode = $mode;
        return $this;
    }

    public function getSoftDeleteMode(): string
    {
        return $this->softDeleteMode;
    }

    protected function reset()
    {
        $entity = $this->getEntity();
        $entity->flushChanges();

        // Rebuild a clean select query: write clauses (fields, values, extra
        // where conditions) would otherwise leak into the post-save reload.
        $this->query = new DBQuery;
        $this->query->set('tables', [$this->table]);

        if ( isset($this->connection) ) {
            $this->query->set('connection', $this->connection);
        }

        if ( $this->id ) {
            $this->query->where("{$this->getTable()->alias()}.{$this->getKey()->scalarName()} = ?", [$this->id]);
        }

        $entity->setCachedAttributesValues([], true);
    }

    public function __serialize(): array
    {
        return array_map(fn(string $prop) => $this->{$prop}, [
            'insert_ignore', 'distinct', 'calc_found_rows', 'softDeleteMode', 
            'with', 'relations', 'pivot', 'connection',
        ]) + [serialize($this->query), serialize($this->entityInstance)];
    }

    public function __unserialize(array $data): void
    {
        [$this->insert_ignore, $this->distinct, $this->calc_found_rows, $this->softDeleteMode, 
            $this->with, $this->relations, $this->pivot, $this->connection, $query, $entity
        ] = $data;
        $this->query = unserialize($query);
        $this->entityInstance = unserialize($entity);
    }
}
