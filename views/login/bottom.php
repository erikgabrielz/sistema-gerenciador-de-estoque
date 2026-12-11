        </section>
    </main>

    <script>
        // Mostrar / esconder a senha
        document.querySelectorAll(".password-toggle").forEach(button => {
            button.addEventListener("click", () => {
                const input = button.parentElement.querySelector("input");
                const show = input.type === "password";
                input.type = show ? "text" : "password";
                button.classList.toggle("active", show);
                button.setAttribute("aria-label", show ? "Esconder senha" : "Mostrar senha");
                input.focus();
            });
        });
    </script>
    <script src="<?php echo Asset::url("/assets/js/hideNotifications.js"); ?>"></script>
<script src="<?php echo Asset::url("/assets/js/cookies.js"); ?>"></script>
</body>
</html>
