<?php require_once __DIR__ . '/../header.php'; ?>
<body class="bg-zinc-950 text-zinc-200 font-sans min-h-screen flex flex-col selection:bg-violet-600 selection:text-white">

    <!-- Top Header Minimalista -->
    <header class="bg-zinc-900 border-b-4 border-violet-600 shadow-md px-6 py-5">
        <div class="max-w-7xl mx-auto flex justify-center">
            <h1 class="m-0"><img src="assets/icon/logo-horizontal.svg" alt="MyGameLibrary" width="131" height="48" style="height:48px;width:auto;display:block"></h1>
        </div>
    </header>

    <main class="flex-1 flex items-center justify-center px-6 py-12">
        <div class="w-full max-w-lg bg-zinc-900 p-8 sm:p-10 rounded-sm border-2 border-zinc-800 shadow-2xl">
            <h2 class="text-2xl font-black text-white uppercase tracking-tight mb-8 text-center border-b-2 border-zinc-800 pb-4">Criar Conta</h2>
            
            <?php if (isset($error)): ?>
                <div class="bg-red-950 border border-red-800 text-red-400 px-4 py-3 rounded-sm mb-6 font-medium text-sm text-center">
                    <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>
            <?php if (isset($success)): ?>
                <div class="bg-emerald-950 border border-emerald-800 text-emerald-400 px-4 py-3 rounded-sm mb-6 font-medium text-sm text-center">
                    <?php echo htmlspecialchars($success); ?>
                    <?php header("refresh:6;url=index.php?action=login");?>
                </div>
            <?php endif; ?>

            <form action="index.php?action=register" method="post" id="registerForm" class="space-y-5">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(\Victi\MyGameLibrary\Services\Csrf::token()); ?>">
                <div>
                    <label for="username" class="block text-xs font-black text-zinc-500 uppercase tracking-widest mb-2">Nome de Usuário</label>
                    <input type="text" id="username" name="username" required
                        class="w-full bg-zinc-950 border-2 border-zinc-800 text-white rounded-sm px-4 py-3 focus:outline-none focus:border-violet-500 transition-colors font-medium">
                    <p id="messageErrorUsername" class="text-red-500 text-xs font-bold mt-1.5 empty:hidden"></p>
                </div>
                
                <div>
                    <label for="email" class="block text-xs font-black text-zinc-500 uppercase tracking-widest mb-2">Email</label>
                    <input type="email" id="email" name="email" required
                        class="w-full bg-zinc-950 border-2 border-zinc-800 text-white rounded-sm px-4 py-3 focus:outline-none focus:border-violet-500 transition-colors font-medium">
                </div>
                
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                    <div>
                        <label for="password" class="block text-xs font-black text-zinc-500 uppercase tracking-widest mb-2">Senha</label>
                        <input type="password" id="password" name="password" required minlength="8"
                            class="w-full bg-zinc-950 border-2 border-zinc-800 text-white rounded-sm px-4 py-3 focus:outline-none focus:border-violet-500 transition-colors font-medium">
                        <p id="passwordStrength" class="text-xs text-zinc-400 mt-1.5">
                            <span id="strengthBar" class="inline-block w-12 h-1 bg-zinc-700 rounded-full"></span>
                            <span id="strengthText" class="ml-2">Fraca</span>
                        </p>
                        <p id="messageErrorPassword" class="text-red-500 text-xs font-bold mt-1.5 empty:hidden"></p>
                        <?php require __DIR__ . '/../partials/password_requirements.php'; ?>
                    </div>

                    <div>
                        <label for="password_confirm" class="block text-xs font-black text-zinc-500 uppercase tracking-widest mb-2">Confirmar Senha</label>
                        <input type="password" id="password_confirm" name="password_confirm" required minlength="8"
                            class="w-full bg-zinc-950 border-2 border-zinc-800 text-white rounded-sm px-4 py-3 focus:outline-none focus:border-violet-500 transition-colors font-medium">
                        <p id="messageErrorConfirmPassword" class="text-red-500 text-xs font-bold mt-1.5 empty:hidden"></p>
                    </div>
                </div>

                <!-- Honeypot: invisível para humanos; bots costumam preencher tudo -->
                <div style="position:absolute;left:-9999px;top:auto;width:1px;height:1px;overflow:hidden;" aria-hidden="true">
                    <label for="website">Não preencha este campo</label>
                    <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
                </div>

                <div class="flex justify-center pt-2">
                    <?php echo \Victi\MyGameLibrary\Services\Turnstile::widget(); ?>
                </div>

                <button type="submit" id="submitBtn" class="btn btn-primary btn-lg w-full mt-8 disabled:cursor-not-allowed">
                    Registrar
                </button>
                
                <div class="mt-6 text-center pt-6 border-t border-zinc-800">
                    <p class="text-zinc-500 font-medium text-sm">Já tem uma conta?</p>
                    <a href="index.php?action=login" class="inline-block mt-1 text-violet-400 hover:text-violet-300 font-bold uppercase tracking-wide transition-colors text-sm">Fazer Login</a>
                </div>
            </form>
        </div>
    </main>
    
    <?php echo \Victi\MyGameLibrary\Services\Turnstile::script(); ?>
    <script src="<?php echo mgl_asset('assets/js/passwordRequirements.js'); ?>"></script>
    <script src="<?php echo mgl_asset('assets/js/validacaoForm.js'); ?>"></script>
</body>
</html>