#!/usr/bin/env python3
"""Проверка наличия PHPDoc над методами в src/ и tests/.

Скрипт обходит PHP-файлы и печатает функции и методы, над которыми
нет закрывающей строки doc-блока. Нужен как линтер: доки обязательны
по конвенции проекта, а глазами их отсутствие пропускается.

Исключения: анонимные классы внутри тестов (строка new class) - там
доки не требуются, и строки с function внутри doc-блоков не ловятся,
потому что проверка идёт по последнему непустому блоку над строкой.
"""

import re
import sys
from pathlib import Path

FUNCTION_RE = re.compile(r"(public|private|protected)\s+function\s+\w+")
ANON_CLASS_RE = re.compile(r"new\s+class\b")

def find_missing(root: Path) -> list[str]:
    problems: list[str] = []
    for php_file in sorted(root.rglob("*.php")):
        lines = php_file.read_text(encoding="utf-8").splitlines()
        for idx, line in enumerate(lines):
            if not FUNCTION_RE.search(line):
                continue
            if ANON_CLASS_RE.search(line):
                continue
            # идём вверх от строки с function, пропускаем пустые строки
            prev = idx - 1
            while prev >= 0 and lines[prev].strip() == "":
                prev -= 1
            has_doc = prev >= 0 and lines[prev].strip().endswith("*/")
            if not has_doc:
                name = FUNCTION_RE.search(line).group(0).split()[-1]
                problems.append(f"{php_file}:{idx + 1}: {name}")
    return problems

def main() -> int:
    roots = [Path("src"), Path("tests")]
    found: list[str] = []
    for root in roots:
        if root.is_dir():
            found.extend(find_missing(root))
    if not found:
        print("PHPDoc: все методы покрыты")
        return 0
    print("PHPDoc: методы без doc-блока:")
    for problem in found:
        print("  " + problem)
    return 1

if __name__ == "__main__":
    sys.exit(main())
