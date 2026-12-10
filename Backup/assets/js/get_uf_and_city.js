function validarCEP(input) {
    const valor = input.value.replace(/\D/g, ''); // Remove tudo que não for número
    input.value = valor.replace(/^(\d{5})(\d)/, '$1-$2'); // Insere o hífen após o quinto dígito

    // Com os 8 dígitos, preenche o endereço automaticamente
    if (valor.length == 8) {
        preencherEndereco(valor);
    }
}

// Só roda nas telas que têm os campos de endereço
if (document.querySelector('#uf') && document.querySelector('#city')) {

    var statesLoaded = fetch(`https://servicodados.ibge.gov.br/api/v1/localidades/estados?orderBy=nome`)
    .then(response => {
        if (!response.ok) {
            throw new Error(`Erro: ${response.status}`);
        }
        return response.json();
    })
    .then(data => {
        let uf = document.querySelector('#uf');
        data.forEach(element => {
            // Na edição, a UF atual já vem como opção; não duplica
            if (uf.querySelector(`option[value="${element.sigla}"]`)) {
                uf.querySelector(`option[value="${element.sigla}"]`).text = `${element.sigla} - ${element.nome}`;
                return;
            }

            const newOption = document.createElement('option');

            // Define o texto e o valor da opção
            newOption.text = `${element.sigla} - ${element.nome}`;
            newOption.value = `${element.sigla}`;

            // Adiciona a opção ao select
            uf.appendChild(newOption);
        });
    })
    .catch(error => {
        console.error('Erro na requisição:', error);
    });
}

function loadCities(uf) {
    return fetch(`https://servicodados.ibge.gov.br/api/v1/localidades/estados/${uf}/municipios`)
    .then(response => {
        if(!response.ok){
            throw new Error(`Erro: ${response.status}`)
        }
        return response.json();
    })
    .then(data => {
        let cities = document.querySelector('#city');
        cities.options.length = 0;

        data.forEach(element => {
            const newOption = document.createElement('option');

            // Define o texto e o valor da opção
            newOption.text = element.nome;
            newOption.value = element.nome;

            // Adiciona a opção ao select
            cities.appendChild(newOption);
        });
    })
    .catch(error => {
        console.error('Erro na requisição:', error);
    });
}

function getCities(e){
    return loadCities(e.target.value);
}

// Busca o CEP no ViaCEP e preenche rua, bairro, estado e cidade
function preencherEndereco(cep) {
    const cepMessage = document.querySelector('#cep-message');

    fetch(`https://viacep.com.br/ws/${cep}/json/`)
    .then(response => {
        if (!response.ok) {
            throw new Error(`Erro: ${response.status}`);
        }
        return response.json();
    })
    .then(async data => {
        if (data.erro) {
            if (cepMessage) cepMessage.textContent = "CEP não encontrado. Preencha o endereço manualmente.";
            return;
        }

        if (cepMessage) cepMessage.textContent = "";

        const street = document.querySelector('#street');
        const district = document.querySelector('#district');

        if (data.logradouro) street.value = data.logradouro;
        if (data.bairro) district.value = data.bairro;

        if (typeof statesLoaded !== "undefined") {
            await statesLoaded;
        }

        // O select2 precisa ser avisado da troca de valor
        $('#uf').val(data.uf).trigger('change.select2');
        await loadCities(data.uf);
        $('#city').val(data.localidade).trigger('change.select2');

        // Leva o cursor direto para o número, que é o que falta preencher
        document.querySelector('#number')?.focus();
    })
    .catch(error => {
        console.error('Erro na requisição:', error);
    });
}
