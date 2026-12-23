<?php
class Memory implements SessionHandlerInterface {
    public function open($p, $n): bool { return true; }
    public function close(): bool { return true; }
    #[\ReturnTypeWillChange]
    public function read($id) { return 'user|s:3:"own";'; }
    public function write($id, $d): bool { return true; }
    public function destroy($id): bool { return true; }
    #[\ReturnTypeWillChange]
    public function gc($t) { return 0; }
}
session_set_save_handler(new Memory(), true);
session_start();
echo $_SESSION['user'];
