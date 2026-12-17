"""Topic classifier: multinomial logistic regression on article embeddings.

The trained model is stored as plain JSON (labels, weights, bias, metadata),
not a pickle, so it is human-readable, safe to load and easy to diff.
"""

from __future__ import annotations

import json
from dataclasses import dataclass, field
from pathlib import Path

import numpy as np


@dataclass
class TopicModel:
    labels: list[str]
    weights: np.ndarray  # (n_labels, dim)
    bias: np.ndarray  # (n_labels,)
    metadata: dict = field(default_factory=dict)

    @property
    def version(self) -> str:
        return self.metadata.get("version", "unversioned")

    def probabilities(self, vectors: np.ndarray) -> np.ndarray:
        logits = vectors @ self.weights.T + self.bias
        logits -= logits.max(axis=1, keepdims=True)
        exp = np.exp(logits)
        return exp / exp.sum(axis=1, keepdims=True)

    def predict(self, vectors: np.ndarray) -> list[dict]:
        probs = self.probabilities(np.asarray(vectors, dtype=np.float32))
        results = []
        for row in probs:
            best = int(row.argmax())
            results.append(
                {
                    "label": self.labels[best],
                    "confidence": round(float(row[best]), 4),
                    "scores": {label: round(float(p), 4) for label, p in zip(self.labels, row, strict=True)},
                }
            )
        return results

    def save(self, path: Path) -> None:
        path.write_text(
            json.dumps(
                {
                    "labels": self.labels,
                    "weights": np.round(self.weights, 6).tolist(),
                    "bias": np.round(self.bias, 6).tolist(),
                    "metadata": self.metadata,
                },
                indent=1,
            )
            + "\n"
        )

    @classmethod
    def load(cls, path: Path) -> TopicModel:
        data = json.loads(path.read_text())
        return cls(
            labels=data["labels"],
            weights=np.array(data["weights"], dtype=np.float32),
            bias=np.array(data["bias"], dtype=np.float32),
            metadata=data.get("metadata", {}),
        )
