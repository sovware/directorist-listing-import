#!/bin/sh

set -eu

repository=$(CDPATH='' cd -- "$(dirname -- "$0")/.." && pwd)
layout=${3:-canonical}
revision=${2:-HEAD}

case "$layout" in
    canonical) directory=directorist-listing-importer ;;
    legacy) directory=directorist-listing-import ;;
    *)
        printf 'Usage: %s [archive.zip] [git revision] [canonical|legacy]\n' "$0" >&2
        exit 2
        ;;
esac

archive=${1:-"$directory.zip"}
case "$archive" in
    /*) ;;
    *) archive="$(pwd)/$archive" ;;
esac

git -C "$repository" archive --format=zip --prefix="$directory/" --output="$archive" "$revision"
