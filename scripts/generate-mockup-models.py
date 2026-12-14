"""Generate Chhapa's original untextured mockup geometry (standard library only)."""
import json
import math
from pathlib import Path
import struct


class Model:
    def __init__(self):
        self.data = bytearray()
        self.doc = {
            "asset": {"version": "2.0", "generator": "Chhapa"},
            "scene": 0, "scenes": [{"nodes": []}], "nodes": [], "meshes": [],
            "buffers": [], "bufferViews": [], "accessors": [], "materials": [],
        }

    def accessor(self, values, fmt, kind, component, bounds=False):
        while len(self.data) % 4:
            self.data.append(0)
        offset = len(self.data)
        for value in values:
            self.data.extend(struct.pack("<" + fmt, *value))
        views = self.doc["bufferViews"]
        views.append({"buffer": 0, "byteOffset": offset, "byteLength": len(self.data) - offset})
        entry = {"bufferView": len(views) - 1, "componentType": component,
                 "count": len(values), "type": kind}
        if bounds:
            entry["min"] = list(map(min, zip(*values)))
            entry["max"] = list(map(max, zip(*values)))
        self.doc["accessors"].append(entry)
        return len(self.doc["accessors"]) - 1

    def mesh(self, name, positions, triangles, color, uv=None, normals=None):
        attributes = {"POSITION": self.accessor(positions, "3f", "VEC3", 5126, True)}
        if uv:
            attributes["TEXCOORD_0"] = self.accessor(uv, "2f", "VEC2", 5126)
        if normals:
            attributes["NORMAL"] = self.accessor(normals, "3f", "VEC3", 5126)
        indices = self.accessor([(i,) for face in triangles for i in face], "H", "SCALAR", 5123)
        self.doc["materials"].append({
            "doubleSided": True,
            "pbrMetallicRoughness": {"baseColorFactor": color, "metallicFactor": 0, "roughnessFactor": 0.8},
        })
        meshes = self.doc["meshes"]
        meshes.append({"name": name, "primitives": [{
            "attributes": attributes, "indices": indices, "material": len(meshes),
        }]})
        self.doc["scenes"][0]["nodes"].append(len(self.doc["nodes"]))
        self.doc["nodes"].append({"name": name, "mesh": len(meshes) - 1})

    def save(self, path):
        self.data.extend(bytes(-len(self.data) % 4))
        self.doc["buffers"].append({"byteLength": len(self.data)})
        metadata = json.dumps(self.doc, separators=(",", ":")).encode()
        metadata += b" " * (-len(metadata) % 4)
        path.write_bytes(
            struct.pack("<4sII", b"glTF", 2, 28 + len(metadata) + len(self.data))
            + struct.pack("<I4s", len(metadata), b"JSON") + metadata
            + struct.pack("<I4s", len(self.data), b"BIN\0") + self.data
        )


def strip(segment_count, row_count):
    stride = segment_count + 1
    faces = []
    for row in range(row_count - 1):
        for col in range(segment_count):
            a = row * stride + col
            b = a + stride
            faces.extend([(a, b, a + 1), (a + 1, b, b + 1)])
    return faces


def rings(model, name, profile, start, extent, color, printing=False):
    segments = 64
    points, uv, normals = [], [], []
    for row, (radius, height) in enumerate(profile):
        for i in range(segments + 1):
            u = i / segments
            angle = start + extent * u
            points.append((radius * math.sin(angle), height, radius * math.cos(angle)))
            uv.append((u, row / (len(profile) - 1)))
            normals.append((math.sin(angle), 0, math.cos(angle)))
    model.mesh(name, points, strip(segments, len(profile)), color,
               uv if printing else None, normals if printing else None)


def mug(path):
    model = Model()
    ceramic = [0.91, 0.86, 0.77, 1]
    # The profile includes the lip, inside wall and both sides of the base.
    rings(model, "Ceramic", [(0, -.63), (.5, -.63), (.53, -.59), (.55, .60),
          (.53, .63), (.49, .63), (.48, .57), (.46, -.49), (0, -.49)],
          0, math.tau, ceramic)
    points = []
    sections, sides = 36, 10
    for i in range(sections + 1):
        theta = -math.pi / 2 + math.pi * i / sections
        for j in range(sides + 1):
            a = math.tau * j / sides
            points.append((.48 + (.43 + .075 * math.cos(a)) * math.cos(theta),
                           (.43 + .075 * math.cos(a)) * math.sin(theta), .075 * math.sin(a)))
    model.mesh("Handle", points, strip(sides, sections + 1), ceramic)
    # Flat artwork reads left to right when viewed from the front.
    rings(model, "PrintableSurface", [(.550, .50), (.537, -.50)],
          -2.33, 4.66, [1, 1, 1, 1], True)
    model.save(path)


def shirt(path):
    model = Model()
    outline = [(-.23, 1), (-.10, .92), (.10, .92), (.23, 1), (.60, .86),
               (.95, .49), (.69, .24), (.51, .44), (.51, -.98), (-.51, -.98),
               (-.51, .44), (-.69, .24), (-.95, .49), (-.60, .86)]
    n = len(outline)
    points = [(x, y, z) for z in (.10, -.10) for x, y in outline] + [(0, .48, z) for z in (.10, -.10)]
    faces = []
    for i in range(n):
        j = (i + 1) % n
        faces.extend([(2*n, j, i), (2*n+1, i+n, j+n), (i, j, j+n), (i, j+n, i+n)])
    model.mesh("Cotton", points, faces, [.82, .86, .89, 1])
    model.mesh("PrintableSurface", [(-.43, .50, .105), (.43, .50, .105),
                                    (-.43, -.575, .105), (.43, -.575, .105)],
               [(0, 2, 1), (1, 2, 3)], [1, 1, 1, 1],
               [(0, 0), (1, 0), (0, 1), (1, 1)])
    model.save(path)


if __name__ == "__main__":
    output = Path(__file__).resolve().parents[1] / "public" / "models"
    output.mkdir(parents=True, exist_ok=True)
    mug(output / "mug.glb")
    shirt(output / "shirt.glb")
