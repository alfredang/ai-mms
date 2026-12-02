<?php
require __DIR__.'/calendar-registration-feed.php';
if(getenv('MMS_CALENDAR_HTTP_FIXTURE')!=='1')throw new RuntimeException('HTTP fixture flag required.');
if(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)!=='/courses/api_tms_registration_feed'){http_response_code(404);exit;}
$controller=new MMD_Courses_Api_Tms_Registration_FeedController();
$controller->request=new CalendarFixtureRequest();$controller->response=new CalendarFixtureResponse();
$controller->request->post=$_SERVER['REQUEST_METHOD']==='POST';$controller->request->key=$_SERVER['HTTP_X_API_KEY']??'';
$controller->request->body=file_get_contents('php://input');$controller->indexAction();
http_response_code($controller->response->status);header('Content-Type: application/json');header('Cache-Control: no-store');echo $controller->response->body;
