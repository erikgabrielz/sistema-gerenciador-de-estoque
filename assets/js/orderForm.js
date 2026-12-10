// Formulário da O.S: checklist, atalhos de prazo e fotos (com redução antes de enviar)
const orderForm = document.getElementById("form-order");

if (orderForm) {

    // ---------- Checklist ----------
    document.querySelectorAll("[data-check-all]").forEach(button => {
        button.addEventListener("click", () => {
            const value = button.dataset.checkAll;
            document.querySelectorAll(`.checklist input[type="radio"][value="${value}"]`).forEach(radio => radio.checked = true);
        });
    });

    // ---------- Prazo: Hoje / Amanhã / 3 dias / 1 semana ----------
    const deadline = document.getElementById("deadline");

    document.querySelectorAll(".deadline-shortcuts [data-days]").forEach(button => {
        button.addEventListener("click", () => {
            const date = new Date();
            date.setDate(date.getDate() + parseInt(button.dataset.days));
            // Data local no formato AAAA-MM-DD (toISOString usaria UTC e poderia pular um dia)
            deadline.value = [date.getFullYear(), String(date.getMonth() + 1).padStart(2, "0"), String(date.getDate()).padStart(2, "0")].join("-");
        });
    });

    // ---------- Fotos ----------
    const photoInput = document.getElementById("photo-input");
    const photosBox = document.getElementById("photos");
    const addButton = photosBox.querySelector(".photo-add");
    const MAX_PHOTOS = 12;
    let newPhotos = []; // arquivos já reduzidos que serão enviados

    // Reduz a foto para no máximo 1600px e JPEG 82% (foto de celular cai de ~5 MB para ~300 KB)
    const shrink = (file) => new Promise((resolve) => {
        const image = new Image();
        image.onload = () => {
            const scale = Math.min(1, 1600 / Math.max(image.width, image.height));
            const canvas = document.createElement("canvas");
            canvas.width = Math.round(image.width * scale);
            canvas.height = Math.round(image.height * scale);
            canvas.getContext("2d").drawImage(image, 0, 0, canvas.width, canvas.height);
            canvas.toBlob(blob => {
                URL.revokeObjectURL(image.src);
                resolve(blob ? new File([blob], file.name.replace(/\.\w+$/, "") + ".jpg", { type: "image/jpeg" }) : file);
            }, "image/jpeg", 0.82);
        };
        image.onerror = () => resolve(file);
        image.src = URL.createObjectURL(file);
    });

    const existingCount = () => photosBox.querySelectorAll(".photo:not(.photo-add):not(.photo-new)").length;

    const syncInput = () => {
        const transfer = new DataTransfer();
        newPhotos.forEach(file => transfer.items.add(file));
        photoInput.files = transfer.files;
    };

    const renderNew = () => {
        photosBox.querySelectorAll(".photo-new").forEach(element => element.remove());

        newPhotos.forEach((file, index) => {
            const item = document.createElement("div");
            item.className = "photo photo-new";
            item.innerHTML = `<img src="${URL.createObjectURL(file)}" alt="" /><button type="button" class="photo-delete" title="Tirar esta foto" data-index="${index}">&times;</button>`;
            photosBox.insertBefore(item, addButton);
        });

        addButton.style.display = existingCount() + newPhotos.length >= MAX_PHOTOS ? "none" : "";
        syncInput();
    };

    photoInput.addEventListener("change", async () => {
        const selected = Array.from(photoInput.files).filter(file => file.type.startsWith("image/"));
        const room = MAX_PHOTOS - existingCount() - newPhotos.length;

        for (const file of selected.slice(0, Math.max(0, room))) {
            newPhotos.push(await shrink(file));
        }

        renderNew();
    });

    photosBox.addEventListener("click", (event) => {
        const button = event.target.closest(".photo-delete");
        if (button) {
            newPhotos.splice(parseInt(button.dataset.index), 1);
            renderNew();
        }
    });

    // Fotos já salvas: clicar marca para remover
    photosBox.querySelectorAll(".photo input[type=checkbox]").forEach(checkbox => {
        checkbox.addEventListener("change", () => checkbox.closest(".photo").classList.toggle("marked", checkbox.checked));
    });
}
