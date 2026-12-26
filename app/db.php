<?php
function db(): PDO {
    static $pdo;
    $dsn = getenv('MARUF_DSN') ?: 'mysql:host=127.0.0.1;dbname=maruf_bookstore;charset=utf8mb4';
    return $pdo ??= new PDO($dsn, getenv('MARUF_USER') ?: 'root', getenv('MARUF_PASSWORD')===false ? '' : getenv('MARUF_PASSWORD'), [
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES=>false
    ]);
}
function query($sql,$args=[]){
    $stmt=db()->prepare($sql);
    $stmt->execute($args);
    return $stmt;
}
function rows($sql,$args=[]){return query($sql,$args)->fetchAll();}
function one($sql,$args=[]){return query($sql,$args)->fetch();}
function transaction(callable $task){
    db()->beginTransaction();
    try {
        $result=$task();
        db()->commit();
        return $result;
    } catch(Throwable $e){
        if(db()->inTransaction()) db()->rollBack();
        throw $e;
    }
}
