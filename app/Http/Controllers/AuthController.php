<?php

namespace App\Http\Controllers;

use App\Exceptions\InvalidCredentialsException;
use App\Http\Controllers\Controller;
use App\Http\Requests\InvitationRequest;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Requests\UserProfilePicRequest;
use App\Http\Resources\RegistrationResource;
use App\Http\Resources\UserResource;
use App\Models\Company;
use App\Models\EmailInvitation;
use App\Models\PasswordReset;
use App\Models\User;
use App\Models\UserRoles;
use App\Services\RegistrationService;
use App\Services\TokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Storage;

class AuthController extends Controller
{
    use Notifiable;

    public function __construct(
        private  RegistrationService $registrationService,
        private  TokenService $tokenService,
    ) {
    }

   

    
    //  * * POST /api/register
     

    public function register(RegisterRequest $request): JsonResponse
    {
        $result = $this->registrationService->register($request->validated());

        $token=InvitationController::sendemail($result['user']);
        
        return  Response::success('Registration successful. Plz check your email to verify your account', [
            'user' => new RegistrationResource($result['user'],$request->validated('company')),
            'account-verify-token'=>$token], 201);
    }

    // **POST /api/login
     
    public function login(LoginRequest $request): JsonResponse
    {
        $remember_token=null;
        $token=null;
        $user =User::where('email', $request->validated('email'))->first();

        if (! $user || ! Hash::check($request->validated('password'), $user->password)) {
            throw new InvalidCredentialsException;
        }
        $user->update(['remember_token'=>null]);

        if ($request->boolean('is_remember')) {
        
        $remember_token = $this->tokenService->issueTokenFor();
        $hash=hash('sha256',$remember_token);
        $user->update(['last_activity'=>now()->timestamp,'remember_token'=>$hash]);
        }
        else{
        $token = $this->tokenService->issueTokenFor();
        $this->tokenService->encryptToken($user,$token);
        }

         return Response::success(
           'Login successful.',[
           'user' => new UserResource($user),  'token' => $token, 'remember_token' => $remember_token],
            200,
           
        );
    }


    

    /**
     ** POST /api/logout
     
     */

    public function logout(Request $request): JsonResponse
    {
     
        $token = $request->attributes->get('current_token');
        
        if( $token){
        $this->tokenService->revoke($token);
        }else{ $request->user()->update(['remember_token'=>null]);}

        return Response::success('Logged out successfully.');
    }

    


    //  * * POST /api/invitation/register/{token}
     

    public function invitationregister(InvitationRequest $request,string $token): JsonResponse
    {
       $result = $this->registrationService->register($request->validated(),$token);
 
        return  Response::success('Registration successful you can now  Login', [
            'user' => new RegistrationResource($result['user'],$result['companyname']),], 201);
    }


    //  * * POST /api/invitation/login/{token}
     

    public function invitationlogin(LoginRequest $request,string $token): JsonResponse
    {  
        $remember_token=null;
        $newtoken=null; 
        $user = User::where('email', $request->validated('email'))->first();

        if (! $user || ! Hash::check($request->validated('password'), $user->password)) {
            throw new InvalidCredentialsException;
        }

        $this->registrationService->login($user,$token);

        $user->refresh();

        $user->update(['remember_token'=>null]);

        if ($request->boolean('is_remember')) {
        
        $remember_token = $this->tokenService->issueTokenFor();
        $hash=hash('sha256',$remember_token);
        $user->update(['last_activity'=>now()->timestamp,'remember_token'=>$hash]);
        }
        else{
        $newtoken = $this->tokenService->issueTokenFor();
        $this->tokenService->encryptToken($user,$newtoken);
        }



         return Response::success(
           'Login successful.',[
           'user' => new UserResource($user),  'token' => $token],
            200,
        );
    }



    //  * * POST /auth/profile-pic
     

    public function profilepic(UserProfilePicRequest $request)
    {
        $user = $request->user();
        $file = $request->file('image'); // Assuming your form request input name is 'profile_pic'

        // Define the filename and directory path
        $directory = 'users';
        $filename = "{$user->id}.".$file->getClientOriginalExtension();

        // Delete the old profile picture if it exists to avoid cluttering storage
        if ($user->file_path && Storage::disk('public')->exists($user->file_path)) {
            Storage::disk('public')->delete($user->file_path);
        }

        // Store the file in storage/app/public/users/{user_id}.jpg
        $path = $file->storeAs($directory, $filename, 'public');

        // Update the user record with the file metadata
        $user->update([
            'file_path'   => $path,                  // e.g., "users/5.jpg"
            'profile_pic' => $file->getClientOriginalName(), // Optional: original file name
            'mime_type'   => $file->getMimeType(),   // e.g., "image/jpeg"
            'file_size'   => $file->getSize(),       // Size in bytes
        ]);

        return  Response::success(
          'Profile picture uploaded successfully.',
          ['user' => new UserResource($user), // Public URL to access the image
        ]);
    }



    //  * * GET /company

     public function dashboard(Request $request): JsonResponse
    {
       $user = $request->user();

        $limit = $request->integer('limit', 5);

        $paginatedCompanies = $user->companies()->paginate($limit);
        
        // Replace the loaded relation with the paginator instance
        $user->setRelation('companies', $paginatedCompanies);
        
        // Load roles if needed
        $user->load('roles');

    

         return Response::success(
           'User Dashboard.',[
           'user' => new UserResource($user)],
            200,
            [
                'current_page' => $paginatedCompanies->currentPage(),
                'last_page' => $paginatedCompanies->lastPage(),
                'per_page' => $paginatedCompanies->perPage(),
                'total' => $paginatedCompanies->total(),
            ]
        );
    }


 //  * * POST /forgetpassword/{token}

 public function forgetpassword(Request $request,string $token): JsonResponse
    {
        $validatedData = $request->validate([
                 'password' => ['required', 'string', 
                        Password::min(8)
                            ->mixedCase()      // Requires at least one uppercase and one lowercase letter
                            ->numbers()        // Requires at least one number
                            ->symbols()        // Requires at least one special character
                        ,'confirmed'],
                ],[ 'password.min' => 'The password must be at least 8 characters long.',
                    'password.confirmed'=>'he password and confirm password field does not match.',
                ]);

        $passtoken= PasswordReset::where('token', $token)->first();

        $user = User::findOrFail($passtoken->user_id); 
        
        $user->update([ 
            'password' => Hash::make($validatedData['password'])
        ]);

        $passtoken->update(['expires_at' => now() ]);


         return Response::success(
           'Password Reset successful.',[
           'user' => new UserResource($user)],
            200,
        );
    }


   

}
