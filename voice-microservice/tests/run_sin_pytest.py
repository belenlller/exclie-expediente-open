"""Corre las pruebas sin pytest (el venv de PROD no lo trae): `python tests/run_sin_pytest.py`.

Solo sirve para pruebas que son funciones `test_*` sin fixtures (salvo `client`). Sale ≠ 0 si falla alguna.
"""
import importlib
import pathlib
import sys
import traceback

ROOT = pathlib.Path(__file__).resolve().parent.parent
sys.path.insert(0, str(ROOT))


def main() -> int:
    failed = 0
    total = 0
    for path in sorted((ROOT / "tests").glob("test_*.py")):
        module = importlib.import_module(f"tests.{path.stem}")
        for name in sorted(n for n in dir(module) if n.startswith("test_")):
            fn = getattr(module, name)
            if not callable(fn):
                continue
            total += 1
            try:
                if fn.__code__.co_argcount == 1 and fn.__code__.co_varnames[0] == "client":
                    from fastapi.testclient import TestClient

                    from app.main import app

                    fn(TestClient(app))
                else:
                    fn()
                print(f"ok    {path.stem}::{name}")  # noqa: T201
            except Exception:  # noqa: BLE001
                failed += 1
                print(f"FALLA {path.stem}::{name}")  # noqa: T201
                traceback.print_exc()
    print(f"\n{total - failed} de {total} pruebas pasaron")  # noqa: T201
    return 1 if failed else 0


if __name__ == "__main__":
    sys.exit(main())
