<?php

use App\Http\Middleware\EnsureMcpEnabled;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Auth::routes();
Route::get('logout', 'Auth\LoginController@logout');
Route::get('/auth/success', [
    'as'   => 'auth.success',
    'uses' => 'Auth\RegisterController@success'
]);

// Health check for container and monitoring: no session, fails if the database is not reachable
Route::get('/up', function () {
    DB::select('select 1');
    return response('OK');
})->withoutMiddleware('web');

Route::view('/impressum', 'legal.impressum')->name("legal.impressum");
Route::view('/datenschutz', 'legal.datenschutz');

Route::get('/order', 'OrderController@index');
Route::get('/order/create/{package}', 'OrderController@create');
Route::post('/order/{package}', 'OrderController@store');

Route::get('/ical/{token}', 'ICalController@feed')
    ->name('ical.feed')
    ->middleware('throttle:30,60');

Route::group(['middleware' => ['auth', 'EnsureClientAssigned', 'web', 'SurveyHandler']], function () {

    Route::redirect('/', '/service');
    Route::get('/home', 'HomeController@index')->name('home');
    Route::get('/mailtest', 'HomeController@mailtest');
    Route::get('/pdf','HomeController@generatePDF');
    Route::match(['get', 'post'], '/sendServicePDF', 'HomeController@sendServicePDF');
    Route::get('/myactivities', 'MyActivitiesController@index')->name('myactivities');
    Route::get('/userguide', 'HomeController@getUserGuide');
    Route::prefix('superadmin')->group(function () {
        Route::get('user', 'UserController@index')->name('superadmin.user');
    });

    Route::resource('qualification', 'QualificationController');

    Route::resource('tag', 'TagController')->except('show');

    Route::resource('user', 'UserController');
    Route::get('user/{id}/activities', 'MyActivitiesController@show')->name('user.activities');
    Route::match(['get', 'post'], 'user/approve/{id}', 'UserController@approve_user');
    Route::post('user/{id}/revoke-ical-token', 'UserController@revokeIcalToken')->name('user.revokeIcalToken');
    Route::post('user/picture', 'UserController@storePicture')->name('user.storePicture');
    Route::post('user/notifications', 'UserController@updateNotifications')->name('user.notifications');
    Route::post('push', 'PushController@store')->name('push.store');
    Route::post('push/check', 'PushController@check')->name('push.check');
    Route::delete('push', 'PushController@destroy')->name('push.destroy');
    Route::get('push/{client}/{type}', 'PushController@open')->name('push.open')->whereNumber('client');
    Route::delete('user/{id}/picture', 'UserController@deletePicture')->name('user.deletePicture');

    Route::get('helper', 'HelperController@index')->name('helper.index');
    Route::post('helper/export', 'HelperController@export')->name('helper.export');
    Route::post('helper/status', 'HelperController@updateStatus')->name('helper.status');
    Route::post('helper/recommendations', 'HelperController@applyRecommendations')->name('helper.recommendations');
    Route::post('helper/recommendations/dismiss', 'HelperController@dismissRecommendations')->name('helper.dismiss');
    Route::post('helper/origin', 'HelperController@updateOrigin')->name('helper.origin');
    Route::post('helper/tags', 'HelperController@addTags')->name('helper.tags');
    Route::put('helper/{userid}', 'HelperController@update')->name('helper.update');

    Route::get('activitylog', 'ActivityLogController@index')->name('activitylog.index');

    Route::resource('client', 'ClientController');
    Route::get('/clientapply', 'ClientController@apply')->name('clientapply');
    Route::post('/client/{clientid}/apply', 'ClientController@applyrequest')->name('clientapplyrequest');
    Route::post('/client/{clientid}/apply/revert', 'ClientController@applyrevert')->name('clientapplyrevert');
    Route::delete('/client/{clientid}/removeuser/{userid}', 'ClientController@removeuser')->name('clientremoveuser');
    Route::post('/client/{clientid}/blockuser/{userid}', 'ClientController@blockuser')->name('client.blockuser');
    Route::post('/client/{clientid}/unblockuser/{userid}', 'ClientController@unblockuser')->name('client.unblockuser');
    Route::any('/client/module', 'ClientController@module')->name('clientmodule');
    Route::get('/changeclient/{client}', 'UserController@setcurrentclient')->name('changeclient');

    Route::resource('service', 'ServiceController');
    Route::get('service/{service}/delete', 'ServiceController@delete')->name('service.delete');
    Route::get('servicehistory', 'ServiceController@history')->name('service.history');
    Route::get('service/finalize/{service}', 'ServiceController@finalize')->name('service.finalize');
    Route::get('service/{service}/inform', 'ServiceController@createServiceInformation')->name('service.createServiceInformation');
    Route::post('service/{service}/inform/store', 'ServiceController@storeServiceInformation')->name('service.storeServiceInformation');

    Route::resource('training', 'TrainingController');
    Route::get('traininghistory', 'TrainingController@history')->name('training.history');
    Route::get('training/{training}/delete', 'TrainingController@destroy')->name('training.delete');
    Route::any('/training/training_user/{training_userid}/delete/', 'TrainingController@delete_training_user')->name('delete_training_user');

    Route::resource('calendar', 'CalendarController');
    Route::get('calendar/{calendar}/delete', 'CalendarController@destroy')->name('calendar.delete');
    
    Route::resource('news', 'NewsController');
    Route::get('news/{news}/delete', 'NewsController@delete')->name('news.delete');

    Route::resource('holiday', 'HolidayController');
    Route::get('holiday/storeservice/{service}', 'HolidayController@storeService')->name('holiday.storeservice');
    Route::get('holiday/storetraining/{training}', 'HolidayController@storeTraining')->name('holiday.storetraining');

    Route::post('qualification_user/create', 'QualificationController@createQualification_User');
    Route::match(['get', 'post'], 'qualification_user/delete/{user_id}/{qualification_id}', 'QualificationController@deleteQualification_User');

    Route::post('client_user/admin', 'ClientController@adminClient_User');
    Route::post('client_user/trainingeditor', 'ClientController@trainingeditorClient_User');
    Route::post('client_user/statisticeditor', 'ClientController@statisticeditorClient_User');

    Route::match(['get', 'post'], 'position/{id}/subscribe', 'PositionController@subscribe');
    Route::match(['get', 'post'], 'position/{positionid}/subscribe_user/{userid}', 'PositionController@subscribe_user');
    Route::match(['get', 'post'], 'position/{id}/unsubscribe', 'PositionController@unsubscribe');
    Route::match(['get', 'post'], 'position/{positionid}/unsubscribe_user/{userid}', 'PositionController@unsubscribe_user');
    Route::post('position/{id}/leave', 'PositionController@leave');
    Route::match(['get', 'post'], 'position/{id}/authorize', 'PositionController@authorizePos');
    Route::match(['get', 'post'], 'position/{id}/deauthorize', 'PositionController@deauthorizePos');
    Route::match(['get', 'post'], 'position/list_notAuthorized', 'PositionController@index_notAuthorized')->name('position.list_notAuthorized');
    Route::match(['get', 'post'], 'position/{id}/position_user', 'PositionController@position_user');

    if (config('mcp.enabled')) {
        Route::delete('assistant/{client}', 'AssistantController@destroy')->name('assistant.destroy')->middleware(EnsureMcpEnabled::class);
    }

    Route::match(['get', 'post'], 'statistic', 'StatisticController@index')->name('statistic');

    Route::resource('survey', 'SurveyController')->withoutMiddleware(['SurveyHandler']);
    Route::post('survey/vote/{surveyid}', 'SurveyController@vote')->name('survey.vote')->withoutMiddleware(['SurveyHandler']);
    Route::get('survey/postpone/{surveyid}', 'SurveyController@postpone')->name('survey.postpone')->withoutMiddleware(['SurveyHandler']);
});
