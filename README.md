# PDF Links em Python

Sistema simples em Flask para:

- criar um link fixo para um PDF
- abrir o PDF direto no navegador
- contar quantas vezes o link foi acessado
- trocar o PDF depois sem mudar a URL

## Como rodar

```bash
python -m venv .venv
.venv\Scripts\activate
pip install -r requirements.txt
python app.py
```

Abra `http://127.0.0.1:5000`.

## Como funciona

- Crie um registro com nome, slug e PDF.
- O link publico fica em `/p/seu-slug`.
- Toda vez que alguem abrir esse link, o contador aumenta.
- Se voce substituir o PDF no painel, a URL continua a mesma.

## Estrutura

- `app.py`: backend Flask
- `templates/`: telas HTML
- `storage/`: banco SQLite e PDFs enviados

## Observacao

O diretorio `storage/` esta no `.gitignore` para evitar subir PDFs e banco local sem querer.
Em producao, troque a `SECRET_KEY`.

## Publicar depois

Esse projeto pode ir para o GitHub como codigo-fonte, mas o GitHub Pages nao roda Flask.
Para publicar de verdade, use uma hospedagem Python como Render, Railway ou similar.

Com Gunicorn, o comando de deploy costuma ser:

```bash
gunicorn app:app
```
