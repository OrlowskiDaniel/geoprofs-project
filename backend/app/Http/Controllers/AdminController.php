<?php

namespace App\Http\Controllers;

use App\Models\UserCredit;
use App\Models\User;
use App\Models\LeaveBalance;
use App\Models\Departments;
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

        if($user->role_id == $adminId){
            $request->validate([
                'email' => 'required|email|unique:user_credits',  
                'password' => 'required|min:8|string',
                'department' => 'required|exists:departments,name',
                'role' => 'required|exists:roles,name',
                'fname' => 'required|string',
                'lname' => 'required|string',
                'employment_day' => 'required|date'
            ]);

            if($request->role == "Administrator"){
                return response()->json("Cannot create a new admin", 403);
            }

            $roleID = DB::table('roles')->where('name', $request->role)->first()->id;
            $departmentID = DB::table('departments')->where('name', $request->department)->first()->id;

            $createdUserCredit = UserCredit::create([
                'email' => $request->email,
                'password_hash' => Hash::make($request->password),
            ]);

            $userID = User::create([
                'role_id' => $roleID,
                'department_id' => $departmentID,
                'user_credit_id' => $createdUserCredit->id,
                'first_name' => $request->fname,
                'last_name' => $request->lname,
                'remarks' => "None",
                'must_change_password' => 1,
                'employment_start_date' => $request->employment_day
            ]);

            LeaveBalance::create([
                'user_id' => $userID->id,
                'leave_type_id' => 2,
                'year' => 2026,
                'days_per_year' => 30,
            ]);
            LeaveBalance::create([
                'user_id' => $userID->id,
                'leave_type_id' => 2,
                'year' => 2027,
                'days_per_year' => 30,
            ]);

            LeaveBalance::create([
                'user_id' => $userID->id,
                'leave_type_id' => 3,
                'year' => 2026,
                'days_per_year' => 3,
            ]);
            LeaveBalance::create([
                'user_id' => $userID->id,
                'leave_type_id' => 3,
                'year' => 2027,
                'days_per_year' => 3,
            ]);

            return response()->json(['succesfully created user' => [
                'name'=> $request->fname,
                'last name'=> $request->lname,
                'role'=> $request->role
            ]]);
        }else {
            return response()->json(
                "youre not a admin", 401
            );
        }
    }

    public function CreateDepartment(Request $request)
    {
        $user = $request->user();
        $adminId = DB::table('roles')->where('name', 'Administrator')->first()->id;

        if($user->role_id == $adminId){
            $request->validate([
                'departmentName' => 'required|unique:departments,name',
                'minimum_presence' => 'required'
            ]);

            Departments::create([
                'name' => $request->departmentName,
                'minimum_presence' => $request->minimum_presence,
            ]);

            return response()->json(['succesfully created department' => [
                'name'=> $request->departmentName,
            ]]);
        }else {
            return response()->json(
                "youre not a admin", 401
            );
        }
    }
}

