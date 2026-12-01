---
modulo: Conta
palavras: conta, perfil, senha, trocar senha, mudar senha, PIN, PIN de assinatura, e-mail, matrícula, CPF, telefone, celular, completar cadastro, registro, criar conta, documentação, guia, meu setor, equipe, coordenador, colaborador, usuário, novo usuário, setor, permissão, acesso, liberar acesso, menu, não aparece, acesso total, integração, integrações, token, token da API, API, chave, site, Home Assistant, Telegram, Poli, revogar token, rotacionar, último uso
---

# Conta — guia de uso

O menu da conta fica no canto superior direito do Lara: clique no círculo com as suas iniciais. Ali estão os atalhos **Perfil**, **Documentação**, **Meu setor** (só para coordenadores), **Usuários** e **Setores** (só para quem administra os acessos), **Integrações** (só para quem cuida dos tokens dos sistemas externos), além de **Sair**.

No **Perfil** cada pessoa cuida dos próprios dados: nome, e-mail, matrícula, CPF (só enquanto não tem), telefone, senha e PIN de assinatura. A **Documentação** leva ao módulo **Docs**, onde ficam os guias de uso dos módulos.

O que cada pessoa enxerga no Lara depende dos **setores** em que ela está. Cada setor recebe permissões (uma por tela ou ação), e quem entra no setor passa a ter tudo o que ele alcança. Três setores têm **acesso total**: Gerência, Diretoria e TI. Além disso, uma pessoa pode receber **permissões individuais**. O coordenador cuida de quem está na equipe dele em **Meu setor**; a TI e a Gerência definem o que cada setor alcança em **Setores** e cuidam das contas em **Usuários**.

## Quem faz o quê

| Para | Permissão (como aparece na tela Setores) |
|---|---|
| Usar o Perfil e a Documentação | Ninguém precisa de permissão: todo mundo logado tem |
| Colocar e tirar colaboradores do próprio setor e cadastrar gente nova nele (Meu setor) | Não é permissão: é ser **coordenador** do setor |
| Criar, editar e excluir usuários, mudar setores e permissões individuais de uma pessoa | Administração › Gerenciar usuários |
| Criar setores, definir o que cada setor alcança e quem é coordenador | Administração › Gerenciar setores e permissões |
| Ver os sistemas externos, os tokens e o último uso de cada um (Integrações) | Administração › Integrações: ver os sistemas externos, os tokens e o último uso de cada um |
| Cadastrar sistema externo e gerar, rotacionar e revogar token (Integrações) | Administração › Integrações: cadastrar sistemas externos e gerar, rotacionar e revogar tokens da API |

As permissões de Administração ficam com os setores de acesso total (Gerência, Diretoria e TI). Quem quiser liberar algo para alguém fala com a TI ou com a Gerência.

## Como trocar minha senha
<!-- telas: profile.edit -->

Clique nas suas iniciais, no canto superior direito, e escolha **Perfil**. No quadro **Atualizar a senha**:

1. Em **Senha Atual**, digite a senha que você usa hoje.
2. Em **Nova Senha**, digite a nova (use pelo menos 8 caracteres).
3. Repita a nova senha em **Confirmação de senha**.
4. Clique em **Salvar**. Aparece uma confirmação rápida ao lado do botão.

A próxima entrada no Lara já é com a senha nova. Se você esqueceu a senha atual e não consegue entrar, a troca precisa ser feita pela TI na tela **Usuários**, que define uma nova senha para você; depois, troque-a pelo Perfil.

O login no Lara pode ser feito com o **e-mail** ou com a **matrícula**, escolhendo a aba no formulário de entrada.

## Como mudar meu nome, e-mail ou matrícula
<!-- telas: profile.edit -->

Clique nas suas iniciais, no canto superior direito, e escolha **Perfil**. No quadro **Informação do Perfil** você altera:

- **Nome**;
- **Matrícula** (até 5 caracteres, ex.: 00123) — é ela que liga a sua conta ao Banco de Horas e ao cadastro de funcionário, e é com ela que você entra no tablet de contratos;
- **Email**, que também serve para entrar no Lara.

Clique em **Salvar**. Se aparecer erro dizendo que o e-mail ou a matrícula já estão em uso, é porque outra conta já tem esse dado: fale com a TI, pode haver uma conta duplicada.

## Como cadastrar meu CPF e telefone
<!-- telas: profile.edit -->

Se falta CPF, e-mail ou telefone na sua conta, o **Perfil** mostra o aviso "Complete o seu cadastro: falta …". Esses dados são usados quando você assina um documento n'O Lara (o nome e o CPF saem impressos) e nos avisos que o sistema manda a você.

1. Clique nas suas iniciais, no canto superior direito, e escolha **Perfil**.
2. No quadro **Informação do Perfil**, preencha **CPF** (com ou sem pontos) e **Telefone**, com o DDD, por exemplo (11) 98765-4321.
3. Clique em **Salvar**.

O CPF só pode ser cadastrado uma vez pelo Perfil: depois de salvo, ele aparece mascarado e não dá mais para mudar ali. Se está errado, peça a quem administra os usuários para corrigir na tela **Usuários**. O telefone e o e-mail você troca quando quiser.

## Como criar a minha conta (registro)

Na tela de entrada, quem ainda não tem conta usa **Registrar**. Preencha **Nome completo**, **E-mail**, **CPF**, **Telefone** (com DDD), **Matrícula** (se tiver) e a senha duas vezes, e clique em **Registrar**. CPF e telefone são obrigatórios. A conta nasce sem setor: você só enxerga o que é de todo mundo logado até um coordenador ou a TI colocar você num setor.

## Como cadastrar ou trocar meu PIN de assinatura
<!-- telas: profile.edit -->

O PIN é uma senha de 6 dígitos usada no tablet de contratos: destrava a sessão e confirma cada assinatura. Clique nas suas iniciais, no canto superior direito, e escolha **Perfil**. No quadro **PIN de Assinatura**:

1. Digite a sua senha do Lara em **Senha Atual** (é pedida de propósito, por segurança).
2. Digite o PIN em **Novo PIN (6 dígitos)** e repita em **Confirmar PIN**.
3. Clique em **Salvar PIN**.

O quadro avisa se você já tem PIN ("PIN definido. Preencha abaixo para trocá-lo.") ou não. A entrada no tablet é feita com **matrícula e PIN**: se a sua matrícula estiver vazia, o quadro avisa para preenchê-la em **Informação do Perfil**.

## Onde encontro os guias e a documentação do Lara
<!-- telas: docs.index -->

Clique nas suas iniciais, no canto superior direito, e escolha **Documentação**: ela abre o módulo **Docs** (também no menu, em **Docs › Documentações**). Os guias de uso de cada módulo, escritos para quem usa o sistema, ficam no conjunto **Guias de uso** (**Docs › Conjuntos**) e abrem para todos os setores. A documentação técnica do Lara (instalação, arquitetura, funcionalidades) é só da TI.

Também dá para perguntar ao HAL, o assistente do chat: ele responde com base nesses mesmos guias e indica a tela onde a tarefa é feita.

## Como colocar alguém da minha equipe no meu setor
<!-- telas: my-sector.index -->

Esta tela é só para **coordenadores**. Clique nas suas iniciais, no canto superior direito, e escolha **Meu setor**. Se você coordena mais de um setor, escolha a equipe na lista **Meus setores** (ou troque depois na caixa de seleção do topo).

No topo aparece o que entrar no setor dá: "Quem entra no setor passa a alcançar:" e a lista das telas. Para colocar alguém que já tem usuário no Lara:

1. No quadro **Colocar no setor**, escolha a pessoa em **Selecione um usuário...**.
2. Clique em **Adicionar**. Ela entra como **colaborador** e, no clique seguinte, já enxerga as telas do setor.

Para tirar, use **Tirar do setor** na lista **Equipe**. A pessoa perde na hora o que o setor dava. Coordenadores não podem ser tirados por aqui ("Coordenador só sai do setor pela tela de Setores.").

O coordenador **não muda o que o setor alcança**: liberar uma tela nova para o setor inteiro é feito pela TI ou pela Gerência, na tela **Setores**. Também não promove ninguém a coordenador.

## Como cadastrar uma pessoa nova na minha equipe
<!-- telas: my-sector.index -->

Coordenadores criam contas pela tela **Meu setor** (clique nas suas iniciais, no canto superior direito). No quadro **Cadastrar pessoa nova**:

1. Preencha **Nome completo** e **E-mail**.
2. Preencha **Matrícula**, **CPF** e **Telefone**, se tiver (recomendado: a matrícula liga a conta ao cadastro de funcionário e ao Banco de Horas, e o CPF é preciso para a pessoa assinar documentos n'O Lara). CPF inválido ou telefone sem DDD são recusados.
3. Defina a **Senha inicial** e repita em **Confirmar senha**.
4. Clique em **Cadastrar e colocar no setor**.

A conta nasce ativa e já como colaboradora do setor. Passe o e-mail (ou a matrícula) e a senha inicial para a pessoa e peça que ela troque a senha no **Perfil**.

Se já existir uma conta com o mesmo e-mail, matrícula ou CPF, O Lara não cria outra: mostra "Essa pessoa já tem usuário" e oferece o botão **Colocar ... no setor**. Se a conta foi excluída, a tela avisa para falar com quem administra os usuários.

## Como criar um usuário no Lara
<!-- telas: users.index -->

Clique nas suas iniciais, no canto superior direito, e escolha **Usuários**. Clique em **Novo usuário**.

1. Em **Dados Pessoais**: **Nome Completo**, **Endereço de E-mail**, **Matrícula** (até 5 caracteres), **CPF** (obrigatório para a pessoa assinar documentos n'O Lara, como diretor ou como "usuário do Lara"; opcional para os demais) e **Telefone** (com DDD; é para onde vão os avisos por WhatsApp).
2. Em **Setores**, escolha para cada setor **Fora do setor**, **Colaborador** ou **Coordenador**. Sem setor, a pessoa só enxerga o que é de todo mundo logado.
3. Em **Senha de Acesso**, defina a **Senha** inicial (mínimo de 8 caracteres) e **Confirmar Senha**.
4. Se for preciso, preencha o **PIN (6 dígitos)** do tablet de contratos.
5. Confira o **Estado da Conta** (Ativo) e clique em **Criar Usuário**.

O Lara abre a edição da pessoa para conferir o **Acesso efetivo**. Se a matrícula for a mesma de um funcionário cadastrado, a pessoa entra também no setor do funcionário, como colaborador.

## Como mudar os setores ou as permissões de uma pessoa
<!-- telas: users.index -->

Clique nas suas iniciais, escolha **Usuários** e clique em **Editar** na pessoa (a busca procura por nome, e-mail, matrícula ou setor). A tela tem três blocos, cada um com seu botão:

- **Dados da conta**: nome, e-mail, matrícula, CPF, telefone, **Estado da Conta**, **PIN de assinatura** e **Nova Senha**. Senha e PIN em branco mantêm os atuais. Clique em **Salvar dados**. É aqui que a TI define uma senha nova para quem esqueceu a sua.
- **Setores**: para cada setor, **Fora do setor**, **Colaborador** ou **Coordenador**. Coordenar dá, além do que o setor alcança, as permissões marcadas como "só coordenadores" e os cargos (aprovar lote, validar contrato…). Clique em **Salvar setores**.
- **Permissões individuais**: em cada permissão, escolha **—** (segue o setor), **Dar** (dá à pessoa algo que o setor dela não dá) ou **Negar** (tira da pessoa mesmo que o setor dê). Clique em **Salvar permissões**.

Ao lado fica o **Acesso efetivo**: cada permissão que a pessoa tem hoje e de onde vem (o setor, "individual" ou acesso total), as **Negadas**, e o **Histórico de acesso** dela.

## Como tirar de uma pessoa uma tela que o setor dela dá
<!-- telas: users.index -->

Quando a pessoa deve continuar no setor, mas sem uma tela ou ação específica:

1. Clique nas suas iniciais, escolha **Usuários** e clique em **Editar** na pessoa.
2. Em **Permissões individuais**, ache a permissão e escolha **Negar**.
3. Clique em **Salvar permissões**.

A negação vence tudo: o setor, a permissão individual e até o **acesso total** (Gerência, Diretoria, TI). Vale no próximo clique da pessoa. Para devolver, volte a permissão para **—**. Na lista de Usuários, quem tem permissão negada aparece com a marca "−1 negada". A negação não tira cargos (aprovar lote, validar contrato…), que dependem de coordenar o setor certo, e ninguém pode negar a si mesmo o acesso a Usuários ou Setores.

## Como liberar uma tela para um setor inteiro
<!-- telas: sectors.index -->

Clique nas suas iniciais, no canto superior direito, e escolha **Setores**. Clique no setor e vá ao bloco **O que o setor alcança**.

1. As permissões aparecem agrupadas pelo nome do módulo no menu (por exemplo, Torneios, Placar Clube, RePET).
2. Em cada uma, escolha **—** (ninguém do setor), **Todos** (todos os membros) ou **Só coordenadores**.
3. Clique em **Salvar permissões do setor**.

A mudança vale no próximo clique de cada membro, sem precisar sair e entrar de novo. Quando uma tela nova é criada no Lara, a permissão dela nasce **sem setor**: precisa ser marcada aqui para os setores que vão usá-la.

Setor com **Acesso total** marcado (em **Dados do Setor**) alcança todas as permissões, e a lista não muda nada enquanto a marca estiver ligada. O acesso total não dá os cargos (aprovar lote, validar contrato, níveis da ordem de compra), que dependem de coordenar o setor certo.

## Como ver quais setores mexem em cada módulo
<!-- telas: sectors.index -->

Clique nas suas iniciais, escolha **Setores** e clique em **Por módulo**. A tela lista cada módulo (Ingressos, Reservas, SIV…) e, em cada um, os setores que alcançam alguma coisa ali e o quê — por exemplo, "Esporte: Eventos, tipos de ingresso e lotes; Check-in na entrada do evento (só coordenadores)". Embaixo dos setores aparecem as pessoas com permissão individual **Dada** ou **Negada** naquele módulo. Os setores de **Acesso total** ficam no topo, porque alcançam todos os módulos.

A tela é só para consulta: clique no nome do setor para mudar o que ele alcança, ou no nome da pessoa para mudar as permissões individuais dela. Use a busca para achar um módulo, um setor, uma permissão ou uma pessoa.

## Como criar um setor e cuidar dos membros
<!-- telas: sectors.index -->

Clique nas suas iniciais e escolha **Setores**. Para criar, clique em **Novo setor**, preencha **Nome do Setor** (igual ao nome do departamento no Banco de Horas) e **Descrição**, e clique em **Criar Setor**. Em seguida, escolha o que ele alcança.

Na tela de um setor:

- **Adicionar Membro**: escolha o **Usuário** e a **Função no Setor** (Colaborador ou Coordenador) e clique em **Adicionar**.
- Em **Membros do Setor**, **Tornar coordenador** / **Tornar colaborador** troca o papel e **Remover** tira a pessoa.
- **Dados do Setor**: nome, descrição e **Acesso total**; clique em **Salvar dados**. Os cargos (Gerência, Comercial, Contabilidade, Diretoria) são reconhecidos pelo nome do setor: não renomeie esses.

Toda mudança fica no **Histórico de acesso** (botão na lista de setores), com quem fez e quando. Um setor só pode ser excluído (ícone de lixeira na lista) quando não tem membros nem funcionários.

## Como ver quando cada sistema externo usou O Lara pela última vez
<!-- telas: api-integrations.index -->

Os sistemas de fora que conversam com O Lara (o site de locação, o HAL, a portaria, o Home Assistant, o bot do Telegram e a Poli) entram com um **token**, uma espécie de senha de sistema. Clique nas suas iniciais e escolha **Integrações**.

Cada cartão é um sistema, com quantos tokens ativos ele tem, o aviso **vence em breve** e o **Último uso**. Clique no cartão para ver a tabela dos tokens: para cada instalação (produção, homologação…) aparecem o **Último uso** (data e hora, há quanto tempo, o endereço IP e a rota chamada), as chamadas dos últimos 7 dias (e as **recusadas**, quando o sistema tentou com token errado), a **Validade** e a **Situação**: ativo, vence em breve, vencido ou revogado.

Embaixo da lista fica **Chamadas sem token da tela**: os sistemas que ainda entram com o token antigo, o mesmo para todos, ou chamam o Monitor de Acesso sem token. Cada linha mostra o IP e a última rota, para descobrir qual sistema é.

## Como gerar o token de um sistema externo
<!-- telas: api-integrations.index -->

1. Clique nas suas iniciais e escolha **Integrações**.
2. Se o sistema ainda não está na lista, abra **Cadastrar integração**, preencha **Nome** (ex.: Site de locação), escolha o **Sistema** e clique em **Cadastrar**.
3. Na tela do sistema, abra **Gerar token** e preencha **Instalação** (onde ele vai ser usado: produção, homologação). Gere um token para cada instalação: assim, revogar um não derruba o outro.
4. Escolha a **Validade**: 30, 90, 180 ou 365 dias, **Até uma data…** ou **Sem validade** (evite: o token só para quando alguém revogar).
5. Confira os **Escopos**, o que o token alcança. O escopo do sistema já vem marcado; marque outro só se o sistema chama aquela parte também. Exceção: a **Assinatura remota (site)** ganha um token separado. Gere outro token na integração do site, desmarque **Site (Next.js)** e marque só **Assinatura remota (site)**. Avise o responsável que esse vai na variável da assinatura, não na do site.
6. Clique em **Gerar token**. O token aparece num quadro amarelo: clique em **Copiar** e passe ao responsável pelo sistema.

O token aparece **uma vez só**. Se fechar a tela sem copiar, rotacione (veja abaixo) para ter um novo.

## Como trocar ou cancelar um token
<!-- telas: api-integrations.index -->

Clique nas suas iniciais, escolha **Integrações**, abra o sistema e, na linha do token, clique em **Rotacionar ou revogar**.

- **Rotacionar** gera um token novo para a mesma instalação, com os mesmos escopos. Escolha a **Validade** do novo e por quantos dias **o antigo continua valendo** (padrão 7), para dar tempo de trocar no sistema sem ele parar. "nada (revoga já)" cancela o antigo na hora.
- **Revogar agora** cancela o token na hora: o sistema que usa esse token para de funcionar. Use quando o token vazou ou a instalação não existe mais. O motivo é opcional e fica registrado.

Para parar um sistema inteiro por um tempo sem revogar os tokens, abra **Editar integração**, desmarque **Ativa** e clique em **Salvar**.

## Por que alguém não vê um módulo ou uma tela no menu

O menu mostra só o que a pessoa tem permissão para usar. Se um módulo ou uma tela não aparece, a pessoa não tem a permissão dela, nem pelo setor nem individualmente. As exceções são InfoClube, Avisos, Empresas e Monitor de Acesso, que todo mundo logado vê.

Para resolver:

1. Quem administra os acessos abre **Usuários**, edita a pessoa e olha o **Acesso efetivo**: ali aparece cada permissão e de onde ela vem.
2. Se a permissão aparece em **Negadas**, foi tirada só desta pessoa: volte-a para **—** em **Permissões individuais**.
3. Se a permissão não está lá, há três caminhos: colocar a pessoa num setor que já tem a permissão (pelo coordenador, em **Meu setor**, ou pela TI, em **Setores**); marcar a permissão para o setor dela em **Setores › O que o setor alcança**; ou dar uma **Permissão individual** só para ela em **Usuários**.
4. Se a permissão do setor está como **Só coordenadores**, só os coordenadores enxergam.

Algumas telas dependem de cargo, não de permissão: por exemplo, **Meu setor** só aparece para quem é coordenador de algum setor, e algumas aprovações exigem coordenar um setor específico.

## Dúvidas comuns

### Esqueci minha senha. Como entro no Lara?

A tela de entrada não tem recuperação de senha. Peça à TI (ou a quem tem acesso à tela **Usuários**) para definir uma senha nova em **Dados da conta › Nova Senha**. Depois de entrar, troque-a no **Perfil**. Lembre que dá para entrar com o e-mail ou com a matrícula.

### Ganhei a permissão, mas a tela ainda não aparece

O acesso é recalculado a cada clique: atualize a página. Se continuar sem aparecer, confira com a TI se a permissão foi marcada para o setor certo e se você está nesse setor (ou se ela está como "Só coordenadores"). O **Acesso efetivo** na tela **Usuários** mostra exatamente o que você tem.

### Apareceu "Essa mudança tiraria de você o acesso a ..."
<!-- telas: users.index, sectors.index -->

O Lara não deixa ninguém tirar de si mesmo o acesso às telas de Usuários e Setores, para não ficar sem como desfazer. Peça a outra pessoa com acesso total para fazer a mudança.

### Apareceu "O setor ... tem acesso total e não pode ficar sem nenhum membro."
<!-- telas: users.index, sectors.index -->

Gerência, Diretoria e TI (os setores de acesso total) precisam ter pelo menos uma pessoa. Coloque outra pessoa no setor antes de tirar a última.

### O site (ou outro sistema) parou depois que mexi num token
<!-- telas: api-integrations.index -->

Veja na tela do sistema, em **Integrações**, a coluna **7 dias**: se aparecem **recusadas**, o sistema está tentando com um token revogado, vencido ou sem o escopo daquela parte. Gere ou rotacione o token e passe o novo ao responsável. Se você desativou a integração, marque **Ativa** de novo.

### Não consigo excluir um setor
<!-- telas: sectors.index -->

Setor com membros ou com funcionários cadastrados não pode ser excluído. Remova os membros em **Membros do Setor** e mude os funcionários de setor no módulo Funcionários antes.

### Não consigo excluir um usuário
<!-- telas: users.index -->

Ninguém exclui a própria conta pela tela **Usuários** ("Você não pode excluir sua própria conta."). Para tirar o acesso de alguém que saiu do clube, outra pessoa com a permissão exclui pela lixeira na lista, ou muda o **Estado da Conta** e tira a pessoa dos setores.

### Sou coordenador, mas Meu setor não aparece no menu

**Meu setor** só aparece para quem está marcado como **Coordenador** em algum setor. Peça à TI ou à Gerência para conferir o seu papel na tela **Setores** (ou na sua edição em **Usuários**).

### Cadastrei uma pessoa em Meu setor e ela não consegue fazer o que precisa
<!-- telas: my-sector.index -->

Ela passa a ter exatamente o que o setor alcança, listado no topo da tela **Meu setor**. Se falta alguma tela, peça à TI ou à Gerência para liberar a permissão para o setor (tela **Setores**) ou só para ela (permissão individual em **Usuários**).

### O que acontece se eu clicar em Deletar Conta no Perfil?
<!-- telas: profile.edit -->

O quadro **Deletar Conta** do Perfil exclui a **sua própria** conta, depois de pedir a sua senha: você sai do Lara e não consegue mais entrar. Não use para trocar de e-mail ou de setor. Se clicou por engano, fale com a TI.
