<?php
// Offline-Test. Die Symcon- und Versandfunktionen sind vollständig simuliert.
const VM_UPDATE = 1, KL_ERROR = 2;
class IPSModuleStrict {
    public int $InstanceID = 10;
    public array $rules = [], $watch = [];
    public string $history = '{}';
    public int $status;
    public function ApplyChanges(): void {}
    function ReadPropertyString($k) {return json_encode($this->rules);}
    function ReadPropertyInteger($k) {return 2;}
    function ReadAttributeString($k) {return $this->history;}
    function WriteAttributeString($k,$v) {$this->history=$v;}
    function GetMessageList() {return $this->watch;}
    function GetReferenceList() {return [];}
    function RegisterReference($id) {}
    function RegisterMessage($id,$msg) {$this->watch[$id]=[$msg];}
    function UnregisterMessage($id,$msg) {unset($this->watch[$id]);}
    function SetTimerInterval($k,$i) {}
    function SetStatus($s) {$this->status=$s;}
    function LogMessage($text,$level) {throw new Exception($text);}
}
function IPS_SemaphoreEnter(...$args) {return true;}
function IPS_SemaphoreLeave(...$args) {}
function IPS_VariableExists($id) {return in_array($id,[1,4,5]);}
function IPS_InstanceExists($id) {return in_array($id,[2,3]);}
function IPS_GetVariable($id) {return ['VariableType'=>$id===4 ? 2 : 0];}
function IPS_GetInstance($id) {return ['ModuleInfo'=>['ModuleID'=>$id]];}
function IPS_GetModule($id) {return ['Prefix'=>$id===2?'VISU':'WFC'];}
function IPS_GetName($id) {return 'Tür';}
function GetValue($id) {return $GLOBALS['values'][$id];}
function VISU_PostNotificationEx(...$args) {$GLOBALS['out'][]=$args;return 123;}
function WFC_PushNotification(...$args) {$GLOBALS['out'][]=$args;return true;}
function check($ok,$name) {
    if (!$ok) throw new Exception($name);
    echo "OK $name\n";
}
$manifest=json_decode(file_get_contents(__DIR__.'/../PushZentrale/module.json'),true,512,JSON_THROW_ON_ERROR);
check(!array_diff(['id','name','type','vendor','aliases','url','parentRequirements','childRequirements','implemented','prefix'],array_keys($manifest))
    && filter_var($manifest['url'], FILTER_VALIDATE_URL),'Modulbeschreibung und URL');
require __DIR__.'/../PushZentrale/module.php';
$values=[1=>false,4=>-14.5,5=>false];
$out=[];
$m=new PushZentrale();
$row=['Enabled'=>true,'Source'=>1,'Clear'=>'Zu','Sound'=>'siren','Priority'=>'Alarm'];
$m->rules=[$row];
$m->ApplyChanges();
$m->Tick();
check(!$out && isset($m->watch[1]),'Überwachung');
$values[1]=true;
$m->MessageSink(0,1,VM_UPDATE,[true,true]);
$m->Tick();
$m->ApplyChanges();
$m->Tick();
check($out===[[2,'Alarm – Symcon','Tür meldet Ein','','siren',0]],'Kachel, Ton, Alarm, keine Duplikate');
$values[1]=false;
$m->Tick();
check(count($out)===2 && $out[1][2]==='Zu','Entwarnung');
$m->rules=[['Enabled'=>true,'Source'=>4,'Op'=>'>','Limit'=>'-15,0','Priority'=>'Warnung','Target'=>3,'Presence'=>5]];
$m->ApplyChanges();
$m->Tick();
check(count($out)===2 && !isset($m->watch[1]),'Anwesenheitsfilter und Abmeldung');
$values[5]=true;
$m->Tick();
check($out[2]===[3,'Warnung – Symcon','Tür meldet -14.5','bell',0],'WebFront und Grenzwert');
$m->rules=[['Source'=>1,'Enabled'=>true,'Delay'=>1,'Repeat'=>2,'Cooldown'=>3]];
$m->ApplyChanges();
$values[1]=true;
$m->Tick();
check(count($out)===3,'Verzögerung');
function ageState($field,$age) {
    global $m;
    $h=json_decode($m->history,true);
    $h[array_key_first($h)][$field]=time()-$age;
    $m->history=json_encode($h);
    $m->Tick();
}
ageState('since',65);
check(count($out)===4 && $out[3][1]==='Info – Symcon','Info nach Wartezeit');
ageState('last',130);
check(count($out)===4,'Sperrzeit');
ageState('last',185);
check(count($out)===5,'Wiederholung');
$m->rules=[['From'=>'26:00']+$row];
$m->ApplyChanges();
check($m->status===201 && str_contains($m->CheckRules(),'HH:MM'),'Fehlerprüfung');
