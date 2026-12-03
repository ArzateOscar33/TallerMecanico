<?php
class Query extends Conexion
{
    private $con;

    public function __construct()
    {
        parent::__construct();
        $this->con = $this->conect();
    }

    private function ejecutar(string $sql, array $params = []): PDOStatement
    {
        $stmt = $this->con->prepare($sql);
        foreach ($params as $key => $value) {
            $param = is_int($key) ? $key + 1 : ':' . ltrim($key, ':');
            $tipo = is_int($value) ? PDO::PARAM_INT : (is_bool($value) ? PDO::PARAM_BOOL : ($value === null ? PDO::PARAM_NULL : PDO::PARAM_STR));
            $stmt->bindValue($param, $value, $tipo);
        }
        $stmt->execute();
        return $stmt;
    }

    private function fallo(PDOException $e, string $metodo, $alternativa)
    {
        error_log('[TallerMecanico][Query][' . $metodo . '] SQLSTATE: ' . $e->getCode());
        // En una transacción nunca ocultamos un fallo: debe revertirse.
        if ($this->con->inTransaction()) { throw $e; }
        return $alternativa;
    }

    public function select(string $sql, array $params = [])
    {
        try { return $this->ejecutar($sql, $params)->fetch(PDO::FETCH_ASSOC); }
        catch (PDOException $e) { return $this->fallo($e, 'select', false); }
    }

    public function selectAll(string $sql, array $params = [])
    {
        try { return $this->ejecutar($sql, $params)->fetchAll(PDO::FETCH_ASSOC); }
        catch (PDOException $e) { return $this->fallo($e, 'selectAll', false); }
    }

    public function save(string $sql, array $datos)
    {
        try { $this->ejecutar($sql, $datos); return 1; }
        catch (PDOException $e) { return $this->fallo($e, 'save', 0); }
    }

    public function insertar(string $sql, array $datos)
    {
        try { $this->ejecutar($sql, $datos); return $this->con->lastInsertId(); }
        catch (PDOException $e) { return $this->fallo($e, 'insertar', 0); }
    }

    // Métodos estrictos para nuevos módulos: propagan excepciones.
    public function ejecutarEstricto(string $sql, array $params = []): PDOStatement
    {
        return $this->ejecutar($sql, $params);
    }

    public function afectar(string $sql, array $params = []): int
    {
        return $this->ejecutar($sql, $params)->rowCount();
    }

    public function enTransaccion(): bool
    {
        return $this->con->inTransaction();
    }

    // Una sola transacción por conexión; no se permiten transacciones anidadas.
    public function transaccion(callable $operacion)
    {
        if ($this->enTransaccion()) {
            throw new LogicException('Ya existe una transacción activa.');
        }
        $this->con->beginTransaction();
        try {
            $resultado = $operacion($this);
            if ($resultado === false) { throw new RuntimeException('Operación cancelada.'); }
            $this->con->commit();
            return $resultado;
        } catch (Throwable $e) {
            if ($this->con->inTransaction()) { $this->con->rollBack(); }
            throw $e;
        }
    }
}
