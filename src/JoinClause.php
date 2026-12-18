<?php
namespace Clicalmani\Database;

use \Clicalmani\Database\SubQueries\DBSubQuery;

class JoinClause implements JoinClauseInterface
{
    /**
     * ON statement
     * 
     * @var string
     */
    public string $on = '';

    /**
     * Table
     * 
     * @var string
     */
    public string $table = '';

    /**
     * Alias name
     * 
     * @var string
     */
    public string $alias;

    /**
     * Join type
     * 
     * @var string
     */
    public string $type;

    /**
     * Sub query
     * 
     * @var string
     */
    public string $sql = '';

    /**
     * Binding
     * 
     * @var array
     */
    public array $bindings = [];

    /**
     * Join Condition
     * 
     * @var string
     */
    public string $condition = '';

    public function __construct(
        private \Clicalmani\Database\QueryInterface $query
    )
    {}

    public function on(string $on) : self
    {
        $this->on = "ON($on)";
        return $this;
    }

    public function to(string $table) : self
    {
        $this->table = $table;
        return $this;
    }

    public function using(string $using) : self
    {
        $this->on = "USING($using)";
        return $this;
    }

    public function as(string $alias) : self
    {
        $this->alias = $alias;
        return $this;
    }

    public function where(string $condition, ?array $bindings = []) : self
    {
        $this->condition .= ' AND ' . $condition;
        $this->bindings   = array_merge($this->bindings, $bindings);
        return $this;
    }

    public function orWhere(string $condition, ?array $bindings = []) : self
    {
        $this->condition .= ' OR ' . $condition;
        $this->bindings   = array_merge($this->bindings, $bindings);
        return $this;
    }

    public function type(string $type) : self
    {
        $this->type = $type;
        return $this;
    }

    public function left() : self
    {
        return $this->type('LEFT');
    }

    public function right() : self
    {
        return $this->type('RIGHT');
    }

    public function inner() : self
    {
        return $this->type('INNER');
    }

    public function outer() : self
    {
        return $this->type('OUTER');
    }

    public function cross() : self
    {
        return $this->type('CROSS');
    }

    public function query(\Closure $callback)
    {
        $subquery = new DBSubQuery($this->query, function(\Clicalmani\Database\QueryInterface $query) use($callback) {
            $callback($query);
        });
        
        $subquery->call();
        
        $subParams = $subquery->getQuery()->getParams('where');

        $sql = (new \Clicalmani\Database\Select(
            $subParams, 
            [],
            \Clicalmani\Core\Support\Facades\DB::executor(),
            QueryType::SELECT
        ))->getSQL();
        
        $subquery->restore();

        $this->sql = $sql;
        
        $this->query->setOptions([...$this->query->getOptions(), ...$subquery->getOptions()]);

        return $this;
    }
}
