from __future__ import annotations

import os
import sqlite3
import uuid
from datetime import datetime
from pathlib import Path

from flask import Flask, abort, flash, g, redirect, render_template, request, send_file, url_for
from werkzeug.utils import secure_filename


BASE_DIR = Path(__file__).resolve().parent
DATA_DIR = BASE_DIR / "storage"
UPLOAD_DIR = DATA_DIR / "uploads"
DATABASE_PATH = DATA_DIR / "app.db"
ALLOWED_EXTENSIONS = {"pdf"}


app = Flask(__name__)
app.config["SECRET_KEY"] = "change-this-secret-before-production"
app.config["MAX_CONTENT_LENGTH"] = 30 * 1024 * 1024


def ensure_storage() -> None:
    DATA_DIR.mkdir(exist_ok=True)
    UPLOAD_DIR.mkdir(exist_ok=True)


def get_db() -> sqlite3.Connection:
    if "db" not in g:
        g.db = sqlite3.connect(DATABASE_PATH)
        g.db.row_factory = sqlite3.Row
    return g.db


def init_db() -> None:
    db = sqlite3.connect(DATABASE_PATH)
    db.execute(
        """
        CREATE TABLE IF NOT EXISTS pdf_links (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            title TEXT NOT NULL,
            slug TEXT NOT NULL UNIQUE,
            stored_filename TEXT NOT NULL,
            original_filename TEXT NOT NULL,
            access_count INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            last_accessed_at TEXT
        )
        """
    )
    db.commit()
    db.close()


@app.teardown_appcontext
def close_db(_: object | None) -> None:
    db = g.pop("db", None)
    if db is not None:
        db.close()


def is_allowed_file(filename: str) -> bool:
    return "." in filename and filename.rsplit(".", 1)[1].lower() in ALLOWED_EXTENSIONS


def save_uploaded_pdf(file_storage) -> tuple[str, str]:
    original_name = secure_filename(file_storage.filename or "")
    if not original_name or not is_allowed_file(original_name):
        raise ValueError("Envie um arquivo PDF valido.")

    stored_name = f"{uuid.uuid4().hex}.pdf"
    destination = UPLOAD_DIR / stored_name
    file_storage.save(destination)
    return stored_name, original_name


def remove_pdf(stored_filename: str) -> None:
    file_path = UPLOAD_DIR / stored_filename
    if file_path.exists():
        file_path.unlink()


def normalize_slug(value: str) -> str:
    cleaned = secure_filename(value).strip("-_").lower()
    return cleaned.replace("_", "-")


def fetch_record_by_slug(slug: str):
    return get_db().execute(
        "SELECT * FROM pdf_links WHERE slug = ?",
        (slug,),
    ).fetchone()


def fetch_record_by_id(record_id: int):
    return get_db().execute(
        "SELECT * FROM pdf_links WHERE id = ?",
        (record_id,),
    ).fetchone()


@app.route("/")
def dashboard():
    records = get_db().execute(
        "SELECT * FROM pdf_links ORDER BY updated_at DESC"
    ).fetchall()
    return render_template("dashboard.html", records=records)


@app.post("/links")
def create_link():
    title = request.form.get("title", "").strip()
    slug = normalize_slug(request.form.get("slug", ""))
    pdf_file = request.files.get("pdf_file")

    if not title:
        flash("Informe um nome para o PDF.", "error")
        return redirect(url_for("dashboard"))

    if not slug:
        flash("Informe um link fixo valido.", "error")
        return redirect(url_for("dashboard"))

    if fetch_record_by_slug(slug):
        flash("Esse link fixo ja existe. Escolha outro slug.", "error")
        return redirect(url_for("dashboard"))

    if pdf_file is None or pdf_file.filename == "":
        flash("Selecione um PDF para enviar.", "error")
        return redirect(url_for("dashboard"))

    try:
        stored_name, original_name = save_uploaded_pdf(pdf_file)
    except ValueError as exc:
        flash(str(exc), "error")
        return redirect(url_for("dashboard"))

    timestamp = datetime.utcnow().isoformat()
    db = get_db()
    db.execute(
        """
        INSERT INTO pdf_links (
            title, slug, stored_filename, original_filename,
            created_at, updated_at
        )
        VALUES (?, ?, ?, ?, ?, ?)
        """,
        (title, slug, stored_name, original_name, timestamp, timestamp),
    )
    db.commit()
    flash("Link criado com sucesso.", "success")
    return redirect(url_for("dashboard"))


@app.route("/links/<int:record_id>")
def manage_link(record_id: int):
    record = fetch_record_by_id(record_id)
    if record is None:
        abort(404)
    return render_template("manage.html", record=record)


@app.post("/links/<int:record_id>/update")
def update_link(record_id: int):
    record = fetch_record_by_id(record_id)
    if record is None:
        abort(404)

    title = request.form.get("title", "").strip()
    slug = normalize_slug(request.form.get("slug", ""))
    pdf_file = request.files.get("pdf_file")

    if not title:
        flash("Informe um nome para o PDF.", "error")
        return redirect(url_for("manage_link", record_id=record_id))

    if not slug:
        flash("Informe um link fixo valido.", "error")
        return redirect(url_for("manage_link", record_id=record_id))

    existing = fetch_record_by_slug(slug)
    if existing is not None and existing["id"] != record_id:
        flash("Esse slug ja esta em uso.", "error")
        return redirect(url_for("manage_link", record_id=record_id))

    stored_filename = record["stored_filename"]
    original_filename = record["original_filename"]

    if pdf_file is not None and pdf_file.filename:
        try:
            new_stored_filename, new_original_filename = save_uploaded_pdf(pdf_file)
        except ValueError as exc:
            flash(str(exc), "error")
            return redirect(url_for("manage_link", record_id=record_id))

        remove_pdf(stored_filename)
        stored_filename = new_stored_filename
        original_filename = new_original_filename

    db = get_db()
    db.execute(
        """
        UPDATE pdf_links
        SET title = ?, slug = ?, stored_filename = ?, original_filename = ?, updated_at = ?
        WHERE id = ?
        """,
        (title, slug, stored_filename, original_filename, datetime.utcnow().isoformat(), record_id),
    )
    db.commit()
    flash("Registro atualizado com sucesso.", "success")
    return redirect(url_for("manage_link", record_id=record_id))


@app.post("/links/<int:record_id>/delete")
def delete_link(record_id: int):
    record = fetch_record_by_id(record_id)
    if record is None:
        abort(404)

    remove_pdf(record["stored_filename"])
    db = get_db()
    db.execute("DELETE FROM pdf_links WHERE id = ?", (record_id,))
    db.commit()
    flash("Link removido com sucesso.", "success")
    return redirect(url_for("dashboard"))


@app.route("/p/<slug>")
def open_pdf(slug: str):
    record = fetch_record_by_slug(slug)
    if record is None:
        abort(404)

    pdf_path = UPLOAD_DIR / record["stored_filename"]
    if not pdf_path.exists():
        abort(404)

    now = datetime.utcnow().isoformat()
    db = get_db()
    db.execute(
        """
        UPDATE pdf_links
        SET access_count = access_count + 1,
            last_accessed_at = ?
        WHERE id = ?
        """,
        (now, record["id"]),
    )
    db.commit()

    return send_file(
        pdf_path,
        mimetype="application/pdf",
        as_attachment=False,
        download_name=record["original_filename"],
        etag=True,
        last_modified=os.path.getmtime(pdf_path),
    )


@app.errorhandler(404)
def not_found(_: Exception):
    return render_template("404.html"), 404


ensure_storage()
init_db()


if __name__ == "__main__":
    app.run(debug=True)
