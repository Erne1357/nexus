{{--
    Alta de una excepción por departamento (RC-02): solo departamentos sin excepción y los estados que el candado deja.
--}}
<div class="mt-2 space-y-2 rounded-box border border-base-300 bg-base-100 p-3" data-testid="exception-form">
    <div>
        <label for="exception-department-{{ $suffix }}" class="mb-1 block text-sm font-medium">Departamento</label>
        <select id="exception-department-{{ $suffix }}" wire:model="exceptionDepartment" class="select select-sm w-full" data-testid="exception-department">
            <option value="">Elige…</option>
            @foreach ($departments as $department)
                <option value="{{ $department['id'] }}">{{ $department['name'] }}</option>
            @endforeach
        </select>
        @error('exceptionDepartment')<p class="mt-1 text-sm text-error" role="alert">{{ $message }}</p>@enderror
    </div>
    <div>
        <label for="exception-state-{{ $suffix }}" class="mb-1 block text-sm font-medium">Estado en ese departamento</label>
        <select id="exception-state-{{ $suffix }}" wire:model="exceptionState" class="select select-sm w-full" data-testid="exception-state">
            <option value="">Elige…</option>
            @foreach ($detail->allowedStates as $option)
                <option value="{{ $option->value }}">{{ $option->label() }}</option>
            @endforeach
        </select>
        @error('exceptionState')<p class="mt-1 text-sm text-error" role="alert">{{ $message }}</p>@enderror
    </div>
    <div class="flex justify-end gap-2">
        <button type="button" class="btn btn-ghost btn-sm max-md:min-h-11" wire:click="cancelException">Cancelar</button>
        <button type="button" class="btn btn-primary btn-sm max-md:min-h-11" wire:click="queueException" data-testid="exception-queue">Agregar</button>
    </div>
</div>
