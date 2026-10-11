<?php
namespace KaarBooking\Component\KaarBooking\Api\Controller;
defined('_JEXEC') or die;
use Joomla\CMS\Factory;
final class CustomerController extends BaseJsonController
{
    private function db(){return Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);}
    private function body():array{$raw=file_get_contents('php://input');if($raw===false||trim($raw)==='')return [];$data=json_decode($raw,true,16);return is_array($data)?$data:[];}
    private function customer():object
    {
        $this->requireAuthenticated();$db=$this->db();$user=$this->app->getIdentity();$q=$db->getQuery(true)->select('*')->from('#__kaar_customers')->where('user_id='.(int)$user->id);$row=$db->setQuery($q,0,1)->loadObject();
        if(!$row){$row=(object)['user_id'=>(int)$user->id,'display_name'=>$user->name,'date_of_birth'=>null,'email_verified_at'=>Factory::getDate()->toSql(),'kyc_status'=>'email_verified','approval_status'=>'pending','city'=>'','state_region'=>'','country_code'=>'IN','postal_code'=>'','marketing_consent'=>0,'created'=>Factory::getDate()->toSql(),'modified'=>null];$db->insertObject('#__kaar_customers',$row,'id');}
        return $row;
    }
    public function display($cachable=false,$urlparams=[]):never
    {
        $c=$this->customer();$this->respond(['data'=>['displayName'=>$c->display_name,'dateOfBirth'=>$c->date_of_birth,'city'=>$c->city,'state'=>$c->state_region,'countryCode'=>$c->country_code,'postalCode'=>$c->postal_code,'kycStatus'=>$c->kyc_status,'approvalStatus'=>$c->approval_status,'marketingConsent'=>(bool)$c->marketing_consent]]);
    }
    public function update():never
    {
        $c=$this->customer();$body=$this->body();$country=strtoupper(preg_replace('/[^A-Za-z]/','',(string)($body['countryCode']??$c->country_code)));if(!preg_match('/^[A-Z]{2}$/',$country))$this->respond(['code'=>'invalid_country','message'=>'countryCode must be a two-letter ISO code.'],422);$dob=(string)($body['dateOfBirth']??($c->date_of_birth??''));$birth=\DateTimeImmutable::createFromFormat('!Y-m-d',$dob);if(!$birth||$birth->format('Y-m-d')!==$dob||$birth>(new \DateTimeImmutable('today'))->modify('-18 years'))$this->respond(['code'=>'age_restricted','message'=>'Passengers must be at least 18 years old to register.'],422);
        $row=(object)['id'=>(int)$c->id,'display_name'=>mb_substr(trim((string)($body['displayName']??$c->display_name)),0,190),'date_of_birth'=>$dob,'city'=>mb_substr(trim((string)($body['city']??$c->city)),0,100),'state_region'=>mb_substr(trim((string)($body['state']??$c->state_region)),0,100),'country_code'=>$country,'postal_code'=>mb_substr(trim((string)($body['postalCode']??$c->postal_code)),0,20),'marketing_consent'=>array_key_exists('marketingConsent',$body)?((bool)$body['marketingConsent']?1:0):(int)$c->marketing_consent,'modified'=>Factory::getDate()->toSql()];
        if($row->display_name==='')$this->respond(['code'=>'invalid_name','message'=>'displayName is required.'],422);$this->db()->updateObject('#__kaar_customers',$row,'id');$this->respond(['data'=>['updated'=>true]]);
    }
}
