"""Render the published TASK cleanup and retry flow."""
from pathlib import Path

from diagrams import Diagram, Edge, Node

with Diagram(
    'Published TASK cleanup | Existing implementation\nDotted arrows: ordered runtime steps, including indirect calls',
    filename=str(Path(__file__).with_suffix('')),
    show=False,
    direction='TB',
    graph_attr={'fontname': 'DejaVu Sans', 'pad': '0.25', 'ranksep': '0.36'},
    node_attr={'fontname': 'DejaVu Sans', 'shape': 'box', 'fixedsize': 'false', 'labelloc': 'c',
               'height': '0.5', 'margin': '0.15,0.09'},
    edge_attr={'fontname': 'DejaVu Sans', 'style': 'dotted'},
):
    select = Node('Agent OS · ProjectEnvironment\nfight-project down selects the Git registration or saved locator', nodeid='select')
    compose = Node('Agent OS → Docker · ProjectCompose / Teardown\nRemove selected resources, or skip if already absent', nodeid='compose')
    proof = Node('Agent OS · ProjectRetirement / WorktreeRemoval\nVerify exact PR and revision for remaining source or ref\nRetire the exact route only when bound', nodeid='proof')
    git = Node('Agent OS → Worktrunk / Git\nCheck the local ref and removal hooks\nIf source remains, check it is clean and save the selected branch\nRemove the checkout and local ref, or just the surviving ref', nodeid='git')
    settings = Node('Agent OS · WorktreeRemoval\nVerify source and ref are gone, then remove selected settings', nodeid='settings')
    retry = Node('Report the failed operation\nRepeat the same down; finish only what remains', nodeid='retry')

    select >> Edge(label='1. Tear down the selected allocation') >> compose
    compose >> Edge(label='2. Selected resources absent') >> proof
    proof >> Edge(label='3. Proof passes; source or ref remains') >> git
    git >> Edge(label='4. Native removal completes') >> settings
    proof >> Edge(label='3a. Only settings remain') >> settings
    git >> Edge(label='4a. Native removal fails') >> retry
