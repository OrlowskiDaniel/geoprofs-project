<?php

namespace App\Http\Controllers;

use App\Models\UseCredit;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AdminController extends Controller
{
    
    public function CreateUser(Request $request)
    {
        $user = $request->user();
        $adminId = DB::table('roles')->where('name', 'Administrator')->first()->id;

        if($user->role_id != $adminId){
            $validated = $request->validate([
                'email' => 'required|email|unique:user_credits',
                'password' => 'required|min:8|string',
                'role' => 'required|exists:roles,name',
                'fname' => 'required|string',
                'lname' => 'required|string'
            ]);

            $createdUserCredit = UseCredit::create([
                'email' => $request->user()->id,
                'password_hash' => $pendingStatus->id,
            ]);

            $createdUser = User::create([
                'user_id' => $request->user()->id,
                'status_id' => $pendingStatus->id,
            ]);

            return response()->json(['succesfully created user' => [
                'name'=> $request->fname,
                'last name'=> $request->lname
            ]]);
        }else {
            return response()->json(
                "youre not a admin", 401
            );
        }
    }
}

