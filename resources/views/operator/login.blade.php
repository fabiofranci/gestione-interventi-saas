@extends('operator.layout') @section('title','Accesso operatore') @section('heading','Accesso operatore') @section('content')
<div class="card"><form method="post">@csrf<label>Email</label><input class="field" type="email" name="email" value="{{ old('email') }}" required autocomplete="username"><label>Password</label><input class="field" type="password" name="password" required autocomplete="current-password"><label><input type="checkbox" name="remember" value="1"> Ricordami</label><br><br><button class="btn">Accedi</button></form></div>
@endsection
