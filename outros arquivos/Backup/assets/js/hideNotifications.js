let msg = document.querySelector(".alert-msg");

if (msg) {
    const hideMessage = () => {
        msg.classList.add("hide");
        setTimeout(() => msg.style.display = "none", 400);
    };

    // Some sozinha depois de 5s, ou na hora se o usuário clicar
    setTimeout(hideMessage, 5000);
    msg.addEventListener("click", hideMessage);
    msg.title = "Clique para fechar";
}
