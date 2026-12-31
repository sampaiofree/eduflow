<div class="space-y-1">
    <label for="password">Crie uma senha</label>
    <div class="relative">
        <input id="password" type="password" name="password" autocomplete="new-password" required minlength="12" maxlength="72"
            class="pr-24! text-base" aria-describedby="password-rule{{ $errors->has('password') ? ' password-error' : '' }}"
            @if($errors->has('password')) aria-invalid="true" @endif>
        <button type="button" class="absolute top-0 right-3" aria-controls="password"
            onclick="const field = document.getElementById('password'); field.type = field.type === 'text' ? 'password' : 'text'; this.textContent = field.type === 'text' ? 'Ocultar' : 'Mostrar'">Mostrar</button>
    </div>
    <small id="password-rule">Use de 12 a 72 caracteres com letras e números.</small>
    @error('password')<p id="password-error" role="alert" class="text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
</div>
