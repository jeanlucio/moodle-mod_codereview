# CodeReview (mod_codereview)

Assess programming work hosted on GitHub, from inside Moodle.

> **Status: alpha, under active development.** The whole flow works end to end: individual and
> group submission, check results, AI review, authorship verification, teacher review and grade
> approval. The activity has not yet been through a published release. Not ready for production
> use.

[Português abaixo](#codereview-mod_codereview-1)

## What it does

Students submit a **public GitHub repository URL** and a **commit SHA**. The activity then:

1. Confirms against the GitHub API that the commit exists and the repository is public.
2. Reads the automated check results that **GitHub Actions already produced** for that commit.
3. Optionally asks an AI provider for a qualitative review of the source code. Where the course or
   the activity turned off its AI tools (Moodle 5.1+), nothing is sent to any provider. When the
   activity gives the AI review a weight, the submission page tells the student that their code is
   sent to an AI service and that the teacher decides the final grade.
4. Compares repository metadata across submissions to verify authorship.
5. Presents all of it on a review screen where **the teacher approves the final grade**.

## Design boundaries

* **The plugin never runs student code.** It never clones and never executes anything. Every
  deterministic check comes from reading results GitHub Actions produced on its own
  infrastructure. This is a permanent architectural boundary, not an MVP limitation.
* **Nothing writes a grade on its own.** Neither the automated checks, nor the AI review, nor the
  authorship signals ever change a grade or block a submission. They produce a suggestion and
  evidence; a human decides.
* **Authorship verification detects exact duplicates only.** It compares Git metadata and content
  hashes, so it catches clones, forks of a peer's repository and byte-identical files. Renaming
  variables or reordering functions defeats it. **The absence of an alert is not proof of
  originality.**

## Trying it out

A ready-made template repository is available:
**[moodle-mod_codereview-template](https://github.com/jeanlucio/moodle-mod_codereview-template)**

It is a small Python exercise with one GitHub Actions job per assessed criterion, which is the
layout this activity expects. One function ships unimplemented on purpose, so a fresh copy has
three of its four checks passing — what a student's first push actually looks like.

Use it as the activity's **template repository**, and press *Use this template* to stand in for a
student. Do not fork it: GitHub disables workflows on forks until someone enables them by hand,
which would leave the activity reporting that no automated check was found.

## Requirements

* Moodle 4.5 or later (tested against 4.5, 5.0, 5.1, 5.2 and 5.3)
* PHP 8.1 or later
* A GitHub repository per student, **public**, with a GitHub Actions workflow

## What students need to know

The repository must be **public**, which means their work is visible to anyone on the internet.
Repository metadata is analysed to verify authorship. When the activity gives the AI review a
weight, their code is sent to an AI service, which suggests a grade that the teacher decides on.
All of this is stated on the submission screen before anything is sent.

## Before adopting it: personal data

This section describes what the plugin does with personal data, so that the institution can decide
whether it fits the law and the policies that apply to it. The plugin does not make an institution
compliant with any data protection law; the institution, as controller, decides how it is used.

* **A public repository is a requirement of the plugin.** Private repositories are not supported.
  A student's work and GitHub username are visible to anyone, and stay visible after the course
  ends unless the student deletes or hides the repository. Consider this before adopting the plugin,
  especially with students under the age of majority.
* **Every student needs a GitHub account.** GitHub's Terms of Service do not allow accounts for
  children under 13, and the account is a contract between the student and GitHub, outside Moodle.
* **What leaves the site.** The repository URL and commit go to the GitHub API. When the AI review
  has a weight, the filtered source code, the activity statement, the rubric and the check results
  go to an AI provider, through `local_aihub` or the Moodle AI subsystem. The prompt carries no
  name, e-mail or login of the student.
* **What is stored.** The submission (repository, commit, the GitHub login of the commit author,
  dates, status), the check results, the AI suggestions, file content hashes, authorship signals and
  the teacher's grade. The Privacy API exports the submission, the check results, the AI suggestions,
  the authorship signals and the grade, and deletes all of the above when a student's data is erased;
  a group submission that other members still hold stays with them. The personal GitHub token is
  exported without its value.
* **Who decides.** Authorship signals and the AI suggestion are information for the teacher. Neither
  changes a grade on its own: the grade reaches the gradebook only after the teacher approves it.

### Reducing the exposure

* **Offer another way to hand in the work** to a student who cannot or does not want to publish it,
  even outside the plugin. Without one, publishing becomes a condition for taking part.
* **Ask students to use a GitHub username that is not their real name**, and to keep their name out
  of the README and of the commit author.
* **Make the repository private, or delete it, once the grade is approved.** The check results,
  the AI suggestion and the authorship data are already stored; from then on the teacher can no
  longer open the code on GitHub or run the checks or the AI review again, so wait until no review of
  the grade is expected.
* **Set the AI weight to 0** where the institution has no basis for sending student code to an AI
  provider, which is often in another country.

## GitHub API token

The API is read-only here, and a token is optional but strongly recommended:

| Level | Where | Rate limit |
|---|---|---|
| Personal token of the activity owner | Preferences > My GitHub token, encrypted | 5000/hour |
| Site token | Site administration, set by the admin, encrypted | 5000/hour, shared |
| No token | — | 60/hour **per IP, shared by the whole site** |

At roughly ten requests per submission, the unauthenticated tier allows about six submissions per
hour for the entire site: it is a demonstration mode, not a production one.

An activity stores only a **pointer** to whose personal token it uses, never the token itself, so
no secret is ever reachable through a course-scoped form. Use a fine-grained personal access token
with read-only access and no write scopes.

### Setting up a personal token

1. **Generate the token on GitHub.** Open *Settings > Developer settings > Personal access tokens >
   Fine-grained tokens* and choose *Generate new token*. Under *Repository access* pick *Public
   repositories (read-only)*, grant no extra permission and choose an expiry date. GitHub shows
   the token only once.
2. **Ask the administrator to enable it.** In the plugin settings, turn on *Allow personal GitHub
   tokens*. The capability *Use a personal GitHub token* (`mod/codereview:usepersonaltoken`) is
   granted to teachers and managers by default, and it counts when held in any course, so no
   site-level role is needed. Without the setting the link in the next step is not shown, which
   looks like a defect but is not; in that case the activity form shows a notice telling the
   teacher to ask the administrator.
3. **Paste the token in Moodle.** Open *Preferences > My GitHub token*, paste it and save. It is
   stored encrypted and never displayed again. Only the owner sees this page. If the token can no
   longer be decrypted (a database moved to a site with another encryption key), the page says so
   and the site token is used until it is saved again.
4. **Use it in the activity.** In the activity settings tick *Use my personal token for this
   activity*; the help icon next to it repeats these steps.

If you would rather have a single token for everyone, the administrator can set the **site token**
in the plugin settings instead, also stored encrypted; the personal token, when ticked, takes
precedence over it.

## Licence

GPL v3 or later.

---

# CodeReview (mod_codereview)

Avaliação de trabalhos de programação hospedados no GitHub, de dentro do Moodle.

> **Estado: alpha, em desenvolvimento ativo.** O fluxo funciona de ponta a ponta: entrega
> individual e em grupo, leitura das checagens, revisão por IA, verificação de autoria, revisão
> docente e aprovação da nota. O plugin ainda não passou por nenhuma release publicada. Não está
> pronto para uso em produção.

## O que faz

O estudante envia a **URL de um repositório público do GitHub** e o **SHA de um commit**. A
atividade então:

1. Confirma contra a API do GitHub que o commit existe e que o repositório é público.
2. Lê o resultado das checagens automáticas que **o GitHub Actions já produziu** para aquele commit.
3. Opcionalmente pede a um provedor de IA uma revisão qualitativa do código-fonte. Onde o curso ou a
   atividade desligou as ferramentas de IA (Moodle 5.1+), nada é enviado a provedor nenhum. Quando a
   atividade dá peso à revisão por IA, a tela de envio avisa o estudante de que o código vai para um
   serviço de IA e de que quem decide a nota final é o professor.
4. Compara metadados dos repositórios entre as entregas para verificar autoria.
5. Apresenta tudo numa tela de revisão onde **o professor aprova a nota final**.

## Fronteiras de projeto

* **O plugin nunca executa o código do estudante.** Nunca clona e nunca roda nada. Toda checagem
  determinística vem da leitura de resultados que o GitHub Actions produziu na infraestrutura dele.
  É uma fronteira arquitetural permanente, não uma limitação de MVP.
* **Nada grava nota sozinho.** Nem as checagens automáticas, nem a revisão por IA, nem os sinais de
  autoria alteram nota ou bloqueiam entrega. Eles produzem uma sugestão e evidências; quem decide é
  uma pessoa.
* **A verificação de autoria detecta apenas duplicata exata.** Compara metadados do Git e hashes de
  conteúdo, então pega clone, fork do repositório de um colega e arquivos byte-idênticos. Renomear
  variáveis ou reordenar funções a derrota. **Ausência de alerta não é prova de originalidade.**

## Para experimentar

Há um repositório-molde pronto:
**[moodle-mod_codereview-template](https://github.com/jeanlucio/moodle-mod_codereview-template)**

É um exercício pequeno em Python com um job do GitHub Actions por critério avaliado, que é o
formato que esta atividade espera. Uma das funções vem sem implementação de propósito, então uma
cópia nova tem três das quatro checagens passando — o que a primeira entrega de um estudante
realmente produz.

Use-o como **repositório-molde** da atividade, e clique em *Use this template* para simular um
estudante. Não faça fork: o GitHub desabilita os workflows em forks até alguém habilitar à mão, e a
atividade acabaria informando que nenhuma checagem automática foi encontrada.

## Requisitos

* Moodle 4.5 ou superior (testado em 4.5, 5.0, 5.1, 5.2 e 5.3)
* PHP 8.1 ou superior
* Um repositório GitHub por estudante, **público**, com um workflow do GitHub Actions

## O que o estudante precisa saber

O repositório precisa ser **público**, ou seja, o trabalho dele fica visível para qualquer pessoa na
internet. Os metadados do repositório são analisados para verificar autoria. Quando a atividade dá
peso à revisão por IA, o código vai para um serviço de IA, que sugere uma nota sobre a qual o
professor decide. Tudo isso é declarado na tela de submissão, antes de qualquer envio.

## Antes de adotar: dados pessoais

Esta seção descreve o que o plugin faz com dados pessoais, para que a instituição decida se ele se
encaixa na lei e nas políticas que se aplicam a ela. O plugin não torna nenhuma instituição conforme
a uma lei de proteção de dados; quem decide como ele é usado é a instituição, como controladora.

* **Repositório público é exigência do plugin.** Repositórios privados não são suportados. O
  trabalho do estudante e o login dele no GitHub ficam visíveis para qualquer pessoa, e continuam
  visíveis depois do fim do curso, a não ser que o estudante apague ou oculte o repositório. Avalie
  isso antes de adotar o plugin, sobretudo com estudantes menores de idade.
* **Todo estudante precisa de uma conta no GitHub.** Os Termos de Serviço do GitHub não permitem
  contas de menores de 13 anos, e a conta é um contrato entre o estudante e o GitHub, fora do
  Moodle.
* **O que sai do site.** A URL do repositório e o commit vão para a API do GitHub. Quando a revisão
  por IA tem peso, o código-fonte filtrado, o enunciado da atividade, a rubrica e o resultado das
  checagens vão para um provedor de IA, pelo `local_aihub` ou pelo subsistema de IA do Moodle. O
  prompt não leva nome, e-mail nem login do estudante.
* **O que fica guardado.** A entrega (repositório, commit, login do GitHub do autor do commit, datas,
  status), o resultado das checagens, as sugestões da IA, os hashes do conteúdo dos arquivos, os
  sinais de autoria e a nota do professor. A Privacy API exporta a entrega, o resultado das
  checagens, as sugestões da IA, os sinais de autoria e a nota, e apaga tudo isso quando os dados de
  um estudante são excluídos; uma entrega de grupo que outros integrantes ainda têm fica com eles. O
  token pessoal do GitHub é exportado sem o valor.
* **Quem decide.** Os sinais de autoria e a sugestão da IA são informação para o professor. Nenhum
  dos dois muda a nota sozinho: a nota só chega ao livro de notas depois que o professor a aprova.

### Como reduzir a exposição

* **Ofereça outra forma de entrega** ao estudante que não pode ou não quer publicar o trabalho,
  mesmo fora do plugin. Sem ela, publicar vira condição para participar.
* **Peça aos estudantes um nome de usuário do GitHub que não seja o nome real**, e que deixem o
  nome fora do README e do autor dos commits.
* **Torne o repositório privado, ou apague-o, depois que a nota for aprovada.** O resultado das
  checagens, a sugestão da IA e os dados de autoria já ficaram guardados; a partir daí o professor
  não consegue mais abrir o código no GitHub nem rodar de novo as checagens ou a revisão por IA,
  então espere até que nenhuma revisão da nota seja esperada.
* **Deixe o peso da IA em 0** onde a instituição não tiver base para enviar o código dos estudantes
  a um provedor de IA, que muitas vezes fica em outro país.

## Token da API do GitHub

O acesso à API aqui é somente leitura, e o token é opcional, mas fortemente recomendado:

| Nível | Onde | Limite de requisições |
|---|---|---|
| Token pessoal do dono da atividade | Preferências > Meu token do GitHub, criptografado | 5000/hora |
| Token de site | Administração do site, definido pelo admin, criptografado | 5000/hora, compartilhado |
| Sem token | — | 60/hora **por IP, compartilhado por todo o site** |

A cerca de dez requisições por entrega, o nível não autenticado permite algo como seis entregas por
hora no site inteiro: é modo de demonstração, não de produção.

A atividade guarda apenas um **ponteiro** para de quem é o token pessoal usado, nunca o token em si,
de modo que nenhum segredo fica alcançável por um formulário de curso. Use um token de acesso
pessoal fine-grained, somente leitura, sem nenhum escopo de escrita.

### Configurando um token pessoal

1. **Gere o token no GitHub.** Abra *Settings > Developer settings > Personal access tokens >
   Fine-grained tokens* e escolha *Generate new token*. Em *Repository access* selecione *Public
   repositories (read-only)*, não conceda nenhuma permissão extra e escolha uma data de validade.
   O GitHub mostra o token uma única vez.
2. **Peça ao administrador que habilite.** Nas configurações do plugin, ligue *Permitir tokens
   pessoais do GitHub*. A capacidade *Usar um token pessoal do GitHub*
   (`mod/codereview:usepersonaltoken`) já vem concedida a professores e gerentes e vale quando
   mantida em qualquer curso, sem precisar de papel no nível do site. Sem a configuração o link do
   passo seguinte não aparece, o que parece
   defeito, mas não é; nesse caso o formulário da atividade mostra um aviso pedindo ao professor
   que procure o administrador.
3. **Cole o token no Moodle.** Abra *Preferências > Meu token do GitHub*, cole e salve. Ele fica
   criptografado e nunca é exibido de novo. Só o dono vê essa página. Se o token não puder mais ser
   descriptografado (um banco levado para um site com outra chave de criptografia), a página avisa, e o
   token do site é usado até que ele seja salvo de novo.
4. **Use na atividade.** Nas configurações da atividade marque *Usar meu token pessoal nesta
   atividade*; o ícone de ajuda ao lado repete esses passos.

Se preferir um token único para todos, o administrador pode definir o **token do site** nas
configurações do plugin, também guardado criptografado; o token pessoal, quando marcado, tem precedência
sobre ele.

## Licença

GPL v3 ou superior.
