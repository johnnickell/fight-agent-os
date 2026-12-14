"""Render the fresh allocation decision and its source/runtime boundary."""
from pathlib import Path

from diagrams import Diagram, Edge, Node

with Diagram(
    'Isolated checkout allocation | Existing implementation\nDotted arrows: ordered local decisions',
    filename=str(Path(__file__).with_suffix('')),
    show=False,
    direction='TB',
    graph_attr={'fontname': 'DejaVu Sans', 'pad': '0.3', 'nodesep': '0.35', 'ranksep': '0.55'},
    node_attr={'fontname': 'DejaVu Sans', 'shape': 'box', 'fixedsize': 'false', 'margin': '0.14,0.1'},
    edge_attr={'fontname': 'DejaVu Sans', 'style': 'dotted'},
):
    selection = Node('1. Qualify the target and Git registrations\nWork, Build, Sync or bin/qa up', nodeid='selection')
    pinned = Node('Keep exact checkout and runtime\nDo not move or recompute either path', nodeid='pinned')
    declaration = Node('2. Read the target layout declaration\n.config/fight-worktree-layout', nodeid='declaration')
    legacy = Node('Keep prior target allocator\nAgent OS rollback: main/.runs/worktrees', nodeid='legacy')
    source = Node('3. Register one sibling checkout\n.worktrees/<repository>/source/<slug>', nodeid='source')
    refused = Node('Refuse fresh allocation\nNo path change or fallback', nodeid='refused')
    runtime = Node('4. Prepare the selected Compose project\n.worktrees/<repository>/runtime/<project>\nPin locator, output and Compose scratch', nodeid='runtime')
    evidence = Node('Canonical main/.runs\nRun evidence, locks and independent reports', nodeid='evidence')

    selection >> Edge(label='Existing or explicitly selected') >> pinned
    selection >> Edge(label='Fresh isolation only') >> declaration
    declaration >> Edge(label='Absent') >> legacy
    declaration >> Edge(label='sibling-v1') >> source
    declaration >> Edge(label='Invalid declaration') >> refused
    source >> Edge(label='Exact Git registration') >> runtime
    selection >> Edge(label='Coordination stays in main') >> evidence
